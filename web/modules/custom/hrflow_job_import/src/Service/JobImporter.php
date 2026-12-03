<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\IntegrityConstraintViolationException;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\hrflow_job_core\Enum\JobStatus;
use Drupal\hrflow_job_import\Event\HrflowJobEvents;
use Drupal\hrflow_job_import\Event\JobSavedEvent;
use Drupal\hrflow_job_import\Exception\TransientImportException;
use Drupal\node\NodeInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Idempotent upsert of one canonical job into a Job Listing node.
 *
 * Concurrency: a per-job Lock API lock serializes workers handling the same
 * job; the unique (provider_id, external_id) key on hrflow_job_identity is
 * the final guarantee. Node and identity writes share one database
 * transaction, so a lost race rolls back cleanly and is retried as an update.
 */
final class JobImporter {

  public const CREATED = 'created';
  public const UPDATED = 'updated';
  public const UNCHANGED = 'unchanged';

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Connection $database,
    private readonly LockBackendInterface $lock,
    private readonly IdentityRepository $identities,
    private readonly JobFieldMapper $mapper,
    private readonly JobChecksumGenerator $checksums,
    private readonly JobDeduplicator $deduplicator,
    private readonly EventDispatcherInterface $eventDispatcher,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Imports a validated canonical job.
   *
   * @return array{result: string, nid: int, duplicates: int}
   *   Outcome.
   *
   * @throws \Drupal\hrflow_job_import\Exception\TransientImportException
   */
  public function import(array $job, int $runId): array {
    $lockName = 'hrflow_job:' . hash('sha256', $job['provider_id'] . '|' . $job['external_id']);
    if (!$this->lock->acquire($lockName, 30)) {
      $this->lock->wait($lockName, 10);
      if (!$this->lock->acquire($lockName, 30)) {
        throw new TransientImportException(sprintf('Job %s:%s is locked by another worker.', $job['provider_id'], $job['external_id']));
      }
    }
    try {
      return $this->doImport($job, $runId);
    }
    finally {
      $this->lock->release($lockName);
    }
  }

  /**
   * Performs the upsert inside a transaction.
   */
  private function doImport(array $job, int $runId): array {
    $now = $this->time->getCurrentTime();
    $checksum = $this->checksums->generate($job);
    $storage = $this->entityTypeManager->getStorage('node');
    $identity = $this->identities->find($job['provider_id'], $job['external_id']);
    $node = ($identity && $identity['nid']) ? $storage->load($identity['nid']) : NULL;
    $changed = !$identity || $identity['checksum'] !== $checksum;
    $targetStatus = $this->targetStatus($job, $node, $changed);

    $identityValues = [
      'source' => $job['source'],
      'checksum' => $checksum,
      'apply_url_hash' => $this->deduplicator->applyUrlHash($job['apply_url']),
      'org_requisition_key' => $this->deduplicator->orgRequisitionKey($job['organization'], $job['requisition_number'] ?? $job['external_id']),
      'status' => $targetStatus->isInactive() ? $targetStatus->value : 'active',
      'last_seen' => $now,
      'last_run_id' => $runId,
      'missing_since' => NULL,
      'changed' => $now,
    ];

    // Unchanged business data: only record that the job was seen.
    if ($node instanceof NodeInterface && $identity['checksum'] === $checksum
      && $identity['status'] === $identityValues['status']
      && $node->get('field_job_status')->value === $targetStatus->value) {
      $this->identities->update((int) $identity['id'], $identityValues);
      $lastSeen = strtotime((string) $node->get('field_last_seen')->value . ' UTC') ?: 0;
      if ($now - $lastSeen > 86400) {
        // Refresh the visible "last seen" date at most daily, without a new revision.
        $node->set('field_last_seen', gmdate(DateNormalizer::STORAGE_DATETIME, $now));
        $node->setNewRevision(FALSE);
        $node->setSyncing(TRUE);
        $node->save();
      }
      return ['result' => self::UNCHANGED, 'nid' => (int) $node->id(), 'duplicates' => 0];
    }

    $transaction = $this->database->startTransaction('hrflow_job_import');
    try {
      $isNew = !$node instanceof NodeInterface;
      if ($isNew) {
        $node = $storage->create(['type' => 'job_listing', 'uid' => 0, 'langcode' => 'en']);
      }
      $this->mapper->apply($node, $job);
      $node->set('field_job_status', $targetStatus->value);
      $node->set('field_checksum', $checksum);
      $node->set('field_sync_run_id', $runId);
      $node->set('field_last_sync', gmdate(DateNormalizer::STORAGE_DATETIME, $now));
      $node->set('field_last_seen', gmdate(DateNormalizer::STORAGE_DATETIME, $now));
      $targetStatus->isPublic() ? $node->setPublished() : $node->setUnpublished();
      $node->setNewRevision(TRUE);
      $node->setRevisionLogMessage(sprintf('%s by synchronization run %d (%s).', $isNew ? 'Created' : 'Updated', $runId, $job['provider_id']));
      $node->setRevisionCreationTime($now);
      $node->save();

      $identityValues['nid'] = (int) $node->id();
      if ($identity) {
        $this->identities->update((int) $identity['id'], $identityValues);
        $identityId = (int) $identity['id'];
      }
      else {
        $identityId = $this->identities->insert($identityValues + [
          'provider_id' => $job['provider_id'],
          'external_id' => $job['external_id'],
          'first_seen' => $now,
        ]);
      }
      $duplicates = $isNew ? $this->deduplicator->flagPotentialDuplicates($identityId, (int) $node->id(), $job['provider_id'], $identityValues['apply_url_hash'], $identityValues['org_requisition_key']) : 0;
    }
    catch (IntegrityConstraintViolationException $e) {
      $transaction->rollBack();
      // Another worker inserted the identity first; retry as an update.
      throw new TransientImportException('Concurrent insert detected for ' . $job['external_id'] . '; will retry as update.', 0, $e);
    }
    catch (\Throwable $e) {
      $transaction->rollBack();
      throw $e;
    }
    unset($transaction);

    $result = $isNew ? self::CREATED : self::UPDATED;
    $this->eventDispatcher->dispatch(new JobSavedEvent($node, $result, $job, $runId), HrflowJobEvents::JOB_SAVED);
    return ['result' => $result, 'nid' => (int) $node->id(), 'duplicates' => $duplicates];
  }

  /**
   * Lifecycle status for incoming data.
   */
  private function targetStatus(array $job, ?NodeInterface $node, bool $changed): JobStatus {
    if ($node && $node->get('field_job_status')->value === JobStatus::Archived->value) {
      // Editors archive jobs deliberately; the feed does not resurrect them.
      return JobStatus::Archived;
    }
    if ($job['status'] === 'closed') {
      return JobStatus::Closed;
    }
    if ($job['closing_at'] && strtotime($job['closing_at'] . ' UTC') < $this->time->getCurrentTime()) {
      return JobStatus::Expired;
    }
    if (!$node) {
      return JobStatus::Published;
    }
    $current = JobStatus::tryFrom((string) $node->get('field_job_status')->value);
    if ($changed) {
      return JobStatus::Updated;
    }
    // Same data: keep the current public status, or re-open a job that was
    // closed by reconciliation and has reappeared in the feed.
    return ($current && $current->isPublic()) ? $current : JobStatus::Published;
  }

}
