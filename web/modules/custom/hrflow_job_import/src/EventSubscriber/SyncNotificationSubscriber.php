<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\EventSubscriber;

use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\hrflow_job_import\Event\HrflowJobEvents;
use Drupal\hrflow_job_import\Event\SyncCompletedEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Invalidates aggregate caches and notifies administrators of failures.
 */
final class SyncNotificationSubscriber implements EventSubscriberInterface {

  /**
   * Cache tag for job statistics (API stats, dashboard, facet counts).
   */
  public const STATS_TAG = 'hrflow_job_stats';

  public function __construct(
    private readonly MailManagerInterface $mailManager,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly CacheTagsInvalidatorInterface $cacheTagsInvalidator,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      HrflowJobEvents::SYNC_COMPLETED => 'onSyncCompleted',
      HrflowJobEvents::JOBS_DEACTIVATED => 'invalidateStats',
    ];
  }

  /**
   * Invalidates statistics caches.
   */
  public function invalidateStats(): void {
    $this->cacheTagsInvalidator->invalidateTags([self::STATS_TAG]);
  }

  /**
   * Handles a finished run.
   */
  public function onSyncCompleted(SyncCompletedEvent $event): void {
    $this->invalidateStats();
    $run = $event->run;
    if ($run['status'] !== 'failed' || $run['dry_run']) {
      return;
    }
    $settings = $this->configFactory->get('hrflow_job_import.settings');
    if (!$settings->get('notify_on_failure')) {
      return;
    }
    $to = $settings->get('notify_email') ?: $this->configFactory->get('system.site')->get('mail');
    if (!$to) {
      $this->logger->warning('Run @run failed but no notification address is configured.', ['@run' => $run['run_id']]);
      return;
    }
    $this->mailManager->mail('hrflow_job_import', 'sync_failure', $to, 'en', ['run' => $run]);
  }

}
