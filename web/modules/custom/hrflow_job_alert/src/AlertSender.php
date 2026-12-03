<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_alert;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\Url;

/**
 * Sends due job alert digests through the Drupal Mail API.
 *
 * In DDEV, mail is captured by Mailpit; automated tests use Drupal's test
 * mail collector, so no real email is ever sent from development or CI.
 */
final class AlertSender {

  public function __construct(
    private readonly AlertRepository $repository,
    private readonly AlertMatcher $matcher,
    private readonly MailManagerInterface $mailManager,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly TimeInterface $time,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  /**
   * Sends all due alerts.
   *
   * @return array{checked: int, sent: int, jobs: int}
   *   Totals.
   */
  public function sendDue(bool $dryRun = FALSE): array {
    $totals = ['checked' => 0, 'sent' => 0, 'jobs' => 0];
    $users = $this->entityTypeManager->getStorage('user');
    $nodes = $this->entityTypeManager->getStorage('node');
    foreach ($this->repository->due() as $alert) {
      $totals['checked']++;
      $account = $users->load($alert['uid']);
      if (!$account || $account->isBlocked() || !$account->getEmail()) {
        continue;
      }
      $nids = $this->matcher->match($alert['criteria'], (int) $alert['last_sent']);
      $now = $this->time->getCurrentTime();
      if (!$nids) {
        if (!$dryRun) {
          $this->repository->update((int) $alert['id'], ['last_sent' => $now]);
        }
        continue;
      }
      $jobs = [];
      foreach ($nodes->loadMultiple($nids) as $node) {
        $jobs[] = ['title' => $node->label(), 'url' => $node->toUrl('canonical', ['absolute' => TRUE])->toString(), 'organization' => $node->get('field_organization')->entity?->label() ?? ''];
      }
      $totals['jobs'] += count($jobs);
      if ($dryRun) {
        continue;
      }
      $result = $this->mailManager->mail('hrflow_job_alert', 'digest', $account->getEmail(), $account->getPreferredLangcode(), [
        'alert' => $alert,
        'jobs' => $jobs,
        'unsubscribe' => Url::fromRoute('hrflow_job_alert.unsubscribe', ['id' => $alert['id'], 'token' => $alert['token']], ['absolute' => TRUE])->toString(),
      ]);
      if (!empty($result['result'])) {
        $this->repository->update((int) $alert['id'], ['last_sent' => $now]);
        $totals['sent']++;
      }
    }
    $this->loggerFactory->get('hrflow_job_alert')->info('Job alerts: @checked checked, @sent sent, @jobs jobs.', ['@checked' => $totals['checked'], '@sent' => $totals['sent'], '@jobs' => $totals['jobs']]);
    return $totals;
  }

}
