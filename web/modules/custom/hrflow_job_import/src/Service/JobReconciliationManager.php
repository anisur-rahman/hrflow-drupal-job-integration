<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\hrflow_job_core\Enum\JobStatus;
use Drupal\hrflow_job_import\Entity\JobProviderConfigInterface;
use Drupal\hrflow_job_import\Event\HrflowJobEvents;
use Drupal\hrflow_job_import\Event\JobsDeactivatedEvent;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Closes jobs that disappeared from a complete, authoritative snapshot.
 *
 * Safety rules (a provider error must never close valid jobs):
 * - Only runs flagged complete_snapshot (full mode, every page read, no
 *   fetch error, invalid ratio below threshold) are reconciled.
 * - The snapshot must contain at least reconciliation_min_records.
 * - If more than reconciliation_max_missing_ratio of active jobs are
 *   missing, reconciliation is aborted and administrators are alerted.
 * - Missing jobs are first flagged (missing_since) and only closed after
 *   the provider's grace period elapsed across later complete snapshots.
 */
final class JobReconciliationManager {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly IdentityRepository $identities,
    private readonly SyncRunRepository $runs,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EventDispatcherInterface $eventDispatcher,
    private readonly TimeInterface $time,
    private readonly AuditLogger $audit,
  ) {}

  /**
   * Reconciles one run.
   *
   * @return array{status: string, flagged: int, closed: int, message: string}
   *   Outcome.
   */
  public function reconcile(int $runId, JobProviderConfigInterface $provider): array {
    $run = $this->runs->load($runId);
    $settings = $this->configFactory->get('hrflow_job_import.settings');
    if (!$run || !$run['complete_snapshot'] || $run['dry_run'] || $run['mode'] !== 'full') {
      return ['status' => 'skipped', 'flagged' => 0, 'closed' => 0, 'message' => 'Run is not a complete authoritative snapshot.'];
    }
    if ((int) $run['fetched'] < max(1, (int) $settings->get('reconciliation_min_records'))) {
      $this->audit->log('reconcile_aborted', 'Snapshot contained too few records to reconcile safely.', ['fetched' => $run['fetched']], $provider->id(), $runId, 'warning');
      return ['status' => 'aborted', 'flagged' => 0, 'closed' => 0, 'message' => 'Snapshot contained too few records.'];
    }
    $missing = $this->identities->findMissing($provider->id(), $runId);
    $active = max(1, $this->identities->countActive($provider->id()));
    $ratio = count($missing) / $active;
    if ($missing && $ratio > (float) $settings->get('reconciliation_max_missing_ratio')) {
      $message = sprintf('Reconciliation aborted: %d of %d active jobs (%.0f%%) are missing, above the safety threshold.', count($missing), $active, $ratio * 100);
      $this->audit->log('reconcile_aborted', $message, [], $provider->id(), $runId, 'warning');
      return ['status' => 'aborted', 'flagged' => 0, 'closed' => 0, 'message' => $message];
    }

    $now = $this->time->getCurrentTime();
    $grace = $provider->getGracePeriodHours() * 3600;
    $storage = $this->entityTypeManager->getStorage('node');
    $flagged = 0;
    $closed = [];
    foreach ($missing as $row) {
      if (empty($row['missing_since'])) {
        $this->identities->update((int) $row['id'], ['missing_since' => $now]);
        $flagged++;
        if ($grace > 0) {
          continue;
        }
        $row['missing_since'] = $now;
      }
      if ($now - (int) $row['missing_since'] < $grace) {
        continue;
      }
      /** @var \Drupal\node\NodeInterface|null $node */
      $node = $row['nid'] ? $storage->load($row['nid']) : NULL;
      if ($node && $node->get('field_job_status')->value !== JobStatus::Archived->value) {
        $node->set('field_job_status', JobStatus::Closed->value);
        $node->setUnpublished();
        $node->setNewRevision(TRUE);
        $node->setRevisionLogMessage(sprintf('Closed by reconciliation: missing from complete snapshots since %s (run %d).', gmdate('c', (int) $row['missing_since']), $runId));
        $node->save();
        $closed[] = (int) $node->id();
      }
      $this->identities->update((int) $row['id'], ['status' => 'closed', 'changed' => $now]);
    }
    if ($closed) {
      $this->runs->increment($runId, ['closed' => count($closed)]);
      $this->eventDispatcher->dispatch(new JobsDeactivatedEvent($closed, 'reconciled'), HrflowJobEvents::JOBS_DEACTIVATED);
    }
    $this->runs->update($runId, ['reconciled' => 1]);
    $message = sprintf('%d missing job(s) flagged, %d closed after the %d hour grace period.', $flagged, count($closed), $provider->getGracePeriodHours());
    $this->audit->log('reconcile', $message, ['closed' => $closed], $provider->id(), $runId);
    return ['status' => 'reconciled', 'flagged' => $flagged, 'closed' => count($closed), 'message' => $message];
  }

}
