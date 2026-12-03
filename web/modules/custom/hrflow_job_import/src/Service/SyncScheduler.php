<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\State\StateInterface;

/**
 * Runs the integration schedule from Drupal cron (or a Kubernetes CronJob).
 *
 * Default cadence (configurable in hrflow_job_import.settings:schedules):
 * fetch due providers every 15 min (each provider also has its own
 * interval), release retries and finalize runs every 5 min, expire hourly,
 * force full reconciliation snapshots every 6 h, weekly retention cleanup.
 * Queue items themselves are processed by cron's queue runner and by
 * "drush queue:run hrflow_job_import" workers.
 */
final class SyncScheduler {

  private const STATE = 'hrflow_job_import.scheduler';

  public function __construct(
    private readonly JobSyncManager $syncManager,
    private readonly JobRetryManager $retries,
    private readonly JobExpirationManager $expiration,
    private readonly StateInterface $state,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly Connection $database,
    private readonly TimeInterface $time,
    private readonly AuditLogger $audit,
  ) {}

  /**
   * Runs every task whose interval elapsed.
   *
   * @return array<string, mixed>
   *   Task results keyed by task name.
   */
  public function run(): array {
    $results = [];
    if ($this->due('queue')) {
      $results['retries_released'] = $this->retries->releaseDue();
      $results['runs_finalized'] = $this->syncManager->finalizePendingRuns();
    }
    if ($this->due('reconcile')) {
      $results['reconcile'] = array_map(static fn($run) => $run['status'], $this->syncManager->syncDue('reconcile', 'full'));
      $this->touch('fetch');
    }
    elseif ($this->due('fetch')) {
      $results['fetch'] = array_map(static fn($run) => $run['status'], $this->syncManager->syncDue('cron'));
    }
    if ($this->due('expire')) {
      $results['expired'] = count($this->expiration->expire());
    }
    if ($this->due('cleanup')) {
      $results['cleanup'] = $this->cleanup();
    }
    return $results;
  }

  /**
   * Next scheduled time of a task (for the dashboard).
   */
  public function nextRun(string $task): int {
    $last = $this->state->get(self::STATE, [])[$task] ?? 0;
    return $last ? $last + $this->interval($task) : $this->time->getCurrentTime();
  }

  /**
   * Deletes data older than the retention policy.
   *
   * @return array<string, int>
   *   Rows deleted per table.
   */
  public function cleanup(): array {
    $retention = $this->configFactory->get('hrflow_job_import.settings')->get('retention') ?: [];
    $now = $this->time->getCurrentTime();
    $deleted = [
      'sync_runs' => $this->database->delete('hrflow_job_sync_run')->condition('started', $now - 86400 * (int) ($retention['sync_runs_days'] ?? 180), '<')->execute(),
      'audit' => $this->database->delete('hrflow_job_audit')->condition('timestamp', $now - 86400 * (int) ($retention['audit_days'] ?? 365), '<')->execute(),
      'quarantine' => $this->database->delete('hrflow_job_quarantine')->condition('created', $now - 86400 * (int) ($retention['quarantine_days'] ?? 90), '<')->condition('status', 'open', '<>')->execute(),
    ];
    $this->audit->log('cleanup', 'Retention cleanup completed.', $deleted);
    return $deleted;
  }

  /**
   * Whether a task is due; marks it as run when it is.
   */
  private function due(string $task): bool {
    $last = $this->state->get(self::STATE, [])[$task] ?? 0;
    if ($this->time->getCurrentTime() - $last < $this->interval($task)) {
      return FALSE;
    }
    $this->touch($task);
    return TRUE;
  }

  /**
   * Records that a task ran now.
   */
  private function touch(string $task): void {
    $all = $this->state->get(self::STATE, []);
    $all[$task] = $this->time->getCurrentTime();
    $this->state->set(self::STATE, $all);
  }

  /**
   * Interval of a task in seconds.
   */
  private function interval(string $task): int {
    $schedules = $this->configFactory->get('hrflow_job_import.settings')->get('schedules') ?: [];
    return max(60, (int) ($schedules[$task] ?? 3600));
  }

}
