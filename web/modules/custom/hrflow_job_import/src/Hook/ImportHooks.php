<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\hrflow_job_import\Service\Redactor;
use Drupal\hrflow_job_import\Service\SyncScheduler;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Hook implementations for HRFlow Job Import.
 */
final class ImportHooks {

  use StringTranslationTrait;

  public function __construct(
    #[Autowire(service: 'hrflow_job_import.scheduler')]
    private readonly SyncScheduler $scheduler,
    #[Autowire(service: 'logger.channel.hrflow_job_import')]
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Implements hook_cron().
   */
  #[Hook('cron')]
  public function cron(): void {
    $results = $this->scheduler->run();
    if ($results) {
      $this->logger->info('Scheduler: @results', ['@results' => json_encode($results)]);
    }
  }

  /**
   * Implements hook_mail().
   */
  #[Hook('mail')]
  public function mail(string $key, array &$message, array $params): void {
    if ($key !== 'sync_failure') {
      return;
    }
    $run = $params['run'];
    $message['subject'] = (string) $this->t('[HRFlow] Synchronization failed for @provider', ['@provider' => $run['provider_id']]);
    $message['body'][] = (string) $this->t('Run @run for provider @provider failed at @time.', [
      '@run' => $run['run_id'],
      '@provider' => $run['provider_id'],
      '@time' => gmdate('Y-m-d H:i:s \U\T\C', (int) ($run['finished'] ?: $run['started'])),
    ]);
    $message['body'][] = (string) $this->t('Error: @error', ['@error' => Redactor::redact((string) $run['error'])]);
    $message['body'][] = (string) $this->t('Existing job listings were left unchanged. Review /admin/hrflow/jobs/history and /admin/hrflow/jobs/errors.');
  }

}
