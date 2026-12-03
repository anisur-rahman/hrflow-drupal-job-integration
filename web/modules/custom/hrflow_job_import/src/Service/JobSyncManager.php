<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\Core\Config\ImmutableConfig;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Queue\QueueFactory;
use Drupal\Core\State\StateInterface;
use Drupal\hrflow_job_import\Entity\JobProviderConfigInterface;
use Drupal\hrflow_job_import\Event\HrflowJobEvents;
use Drupal\hrflow_job_import\Event\SyncCompletedEvent;
use Drupal\hrflow_job_import\Exception\ProviderException;
use Drupal\hrflow_job_import\Provider\FetchContext;
use Drupal\hrflow_job_import\Provider\JobProviderInterface;
use Drupal\hrflow_job_import\Provider\JobProviderManager;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Orchestrates synchronization runs.
 *
 * Pipeline: load provider -> lock -> create run -> authenticate & fetch
 * (paged/streamed) -> normalize -> validate -> checksum -> in-run dedupe ->
 * mark seen -> enqueue -> (queue workers import) -> finalize: reconcile
 * complete snapshots, expire, report, notify.
 */
final class JobSyncManager {

  public const CHECKPOINT_STATE = 'hrflow_job_import.checkpoints';

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly JobProviderManager $providerManager,
    private readonly JobNormalizer $normalizer,
    private readonly JobValidator $validator,
    private readonly JobChecksumGenerator $checksums,
    private readonly JobDeduplicator $deduplicator,
    private readonly SyncRunRepository $runs,
    private readonly QuarantineRepository $quarantine,
    private readonly JobReconciliationManager $reconciliation,
    private readonly JobExpirationManager $expiration,
    private readonly JobApiClient $apiClient,
    private readonly ProviderHealth $health,
    private readonly JobRetryManager $retries,
    private readonly AuditLogger $audit,
    private readonly QueueFactory $queueFactory,
    private readonly LockBackendInterface $lock,
    private readonly StateInterface $state,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly Connection $database,
    private readonly EventDispatcherInterface $eventDispatcher,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Loads a provider configuration.
   *
   * @throws \InvalidArgumentException
   */
  public function loadProvider(string $providerId): JobProviderConfigInterface {
    $provider = $this->entityTypeManager->getStorage('hrflow_job_provider')->load($providerId);
    if (!$provider instanceof JobProviderConfigInterface) {
      throw new \InvalidArgumentException(sprintf('Unknown provider "%s".', $providerId));
    }
    return $provider;
  }

  /**
   * Enabled providers ordered by weight.
   *
   * @return \Drupal\hrflow_job_import\Entity\JobProviderConfigInterface[]
   *   Providers.
   */
  public function enabledProviders(): array {
    $providers = $this->entityTypeManager->getStorage('hrflow_job_provider')->loadByProperties(['status' => TRUE]);
    uasort($providers, static fn($a, $b) => $a->get('weight') <=> $b->get('weight'));
    return $providers;
  }

  /**
   * Synchronizes one provider.
   *
   * @param string $providerId
   *   Provider configuration ID.
   * @param array{trigger?: string, dry_run?: bool, mode?: ?string, force?: bool} $options
   *   Options. "force" allows syncing a disabled provider (manual runs).
   *
   * @return array<string, mixed>
   *   The final run record (plus "classification" for dry runs).
   */
  public function sync(string $providerId, array $options = []): array {
    $options += ['trigger' => 'manual', 'dry_run' => FALSE, 'mode' => NULL, 'force' => FALSE];
    $provider = $this->loadProvider($providerId);
    if (!$provider->status() && !$options['force']) {
      throw new \InvalidArgumentException(sprintf('Provider "%s" is disabled.', $providerId));
    }
    $mode = $options['mode'] ?: $provider->getImportMode();
    $dryRun = (bool) $options['dry_run'];

    $lockName = 'hrflow_sync:' . $providerId;
    if (!$dryRun && !$this->lock->acquire($lockName, 1800)) {
      $runId = $this->runs->create($providerId, $options['trigger'], $mode, $dryRun);
      $this->runs->update($runId, ['status' => 'skipped', 'finished' => $this->time->getCurrentTime(), 'error' => 'Another synchronization of this provider is running.']);
      return $this->runs->load($runId);
    }

    $runId = $this->runs->create($providerId, $options['trigger'], $mode, $dryRun);
    $started = hrtime(TRUE);
    // The checkpoint is the wall-clock start of the run, so records changed
    // while this run was fetching are picked up by the next incremental run.
    $runStartedAt = $this->time->getCurrentTime();
    $adapter = $this->providerManager->createForProvider($provider);
    $checkpoints = $this->state->get(self::CHECKPOINT_STATE, []);
    $since = NULL;
    if ($mode === 'incremental' && !empty($checkpoints[$providerId]) && $adapter->supportsIncremental()) {
      $since = new \DateTimeImmutable('@' . (int) $checkpoints[$providerId]);
    }
    elseif ($mode === 'incremental') {
      // First incremental run (or unsupported): fall back to a full snapshot.
      $mode = 'full';
      $this->runs->update($runId, ['mode' => 'full']);
    }
    // Conditional (ETag / If-Modified-Since) requests are used for scheduled
    // runs only; manual and reconciliation runs always download everything.
    $context = new FetchContext($mode, $since, $dryRun, $provider->getMaxPages(), $options['trigger'] === 'cron');
    $this->audit->log('sync_start', sprintf('%s %s synchronization started (%s).', $dryRun ? 'Dry-run' : 'Live', $mode, $options['trigger']), [], $providerId, $runId);

    $classification = ['new' => 0, 'updated' => 0, 'unchanged' => 0];
    try {
      $stats = $this->processRecords($adapter, $adapter->fetch($context), $runId, $dryRun, $classification);
      $invalidRatio = $stats['fetched'] ? $stats['quarantined'] / $stats['fetched'] : 0;
      $trusted = $invalidRatio <= (float) $this->settings()->get('invalid_ratio_abort_threshold');
      if (!$trusted) {
        $context->notes[] = sprintf('Snapshot not trusted for reconciliation: %.0f%% of records invalid.', $invalidRatio * 100);
      }
      $this->runs->update($runId, [
        'fetched_at' => $this->time->getCurrentTime(),
        'http_status' => $context->httpStatus,
        'response_time_ms' => $context->averageResponseTime(),
        'pages' => $context->pages,
        'complete_snapshot' => (int) ($mode === 'full' && $context->complete && $trusted && !$context->notModified),
        'status' => $dryRun ? 'completed' : 'queued',
        'error' => $context->notes ? implode(' ', $context->notes) : NULL,
      ]);
      if (!$dryRun) {
        $this->apiClient->commitValidators($providerId, $context);
        $checkpoints[$providerId] = $runStartedAt;
        $this->state->set(self::CHECKPOINT_STATE, $checkpoints);
        $this->archiveFiles($adapter, $context);
      }
      $this->health->recordSuccess($providerId, $context->averageResponseTime());
    }
    catch (ProviderException $e) {
      $this->handleFetchFailure($provider, $runId, $e, $context);
    }
    catch (\Throwable $e) {
      $this->handleFetchFailure($provider, $runId, new ProviderException('Unexpected error: ' . $e->getMessage(), 0, FALSE, NULL, $e), $context);
    }
    finally {
      $this->runs->update($runId, ['duration_ms' => (int) ((hrtime(TRUE) - $started) / 1e6)]);
      if (!$dryRun) {
        $this->lock->release($lockName);
      }
    }

    if ($dryRun) {
      $this->runs->update($runId, ['finished' => $this->time->getCurrentTime(), 'created' => $classification['new'], 'updated' => $classification['updated'], 'unchanged' => $classification['unchanged']]);
      $run = $this->runs->load($runId);
      $run['classification'] = $classification;
      return $run;
    }
    $run = $this->runs->load($runId);
    if ($run['status'] === 'queued' && (int) $run['queued'] === 0) {
      $this->finalizeRun($runId);
    }
    return $this->runs->load($runId);
  }

  /**
   * Normalizes, validates and enqueues raw records.
   *
   * Shared by API syncs, uploads and "drush hrflow:jobs:validate".
   *
   * @param \Drupal\hrflow_job_import\Provider\JobProviderInterface $adapter
   *   Adapter bound to a provider.
   * @param iterable $records
   *   Raw provider records.
   * @param int $runId
   *   Run ID (0 for pure validation).
   * @param bool $dryRun
   *   Do not write anything except the run record.
   * @param array $classification
   *   Receives new/updated/unchanged counts for dry runs.
   * @param callable|null $onValid
   *   Optional consumer for valid jobs instead of the queue (Batch API).
   *
   * @return array<string, int>
   *   Counters.
   */
  public function processRecords(JobProviderInterface $adapter, iterable $records, int $runId, bool $dryRun, array &$classification = [], ?callable $onValid = NULL): array {
    $provider = $adapter->getProvider();
    $queue = $this->queueFactory->get(JobRetryManager::QUEUE, TRUE);
    $limit = (int) $this->settings()->get('max_records_per_run');
    $stats = ['fetched' => 0, 'queued' => 0, 'quarantined' => 0, 'duplicates' => 0];
    $seen = [];
    $seenBuffer = [];
    try {
      foreach ($records as $raw) {
        if (++$stats['fetched'] > $limit) {
          throw new ProviderException(sprintf('Run exceeded the %d record limit.', $limit));
        }
        $result = $this->normalizer->normalize($adapter, $raw);
        $job = $result['job'];
        $errors = $result['errors'];
        $externalId = (string) ($job['external_id'] ?? '');
        if ($externalId !== '') {
          // Seen in the feed even if invalid, so reconciliation never closes it.
          $seenBuffer[] = $externalId;
        }
        if (!$errors) {
          $errors = $this->validator->validate($job, $provider->getAllowedApplyDomains());
        }
        if ($errors) {
          $stats['quarantined']++;
          if (!$dryRun && $runId) {
            $this->quarantine->add($runId, $provider->id(), $externalId, 'invalid', $errors, ['raw' => $raw, 'normalized' => $job]);
          }
          continue;
        }
        if (isset($seen[$externalId])) {
          // Same job twice in one feed: idempotent, keep the first.
          $stats['duplicates']++;
          continue;
        }
        $seen[$externalId] = TRUE;
        $checksum = $this->checksums->generate($job);
        if ($dryRun) {
          $outcome = $this->deduplicator->classify($provider->id(), $externalId, $checksum);
          $classification[$outcome] = ($classification[$outcome] ?? 0) + 1;
          continue;
        }
        if ($onValid) {
          $onValid($job);
        }
        else {
          $queue->createItem(['run_id' => $runId, 'provider_id' => $provider->id(), 'job' => $job, 'attempt' => 0]);
        }
        $stats['queued']++;
        if (count($seenBuffer) >= 500) {
          $this->markSeen($provider->id(), $runId, $seenBuffer, $dryRun);
          $seenBuffer = [];
        }
      }
    }
    finally {
      // Count what was queued even when the fetch fails part-way through.
      $this->markSeen($provider->id(), $runId, $seenBuffer, $dryRun);
      if ($runId) {
        $this->runs->increment($runId, $stats);
      }
    }
    return $stats;
  }

  /**
   * Called by the queue worker after an item reached a final state.
   *
   * @param int $runId
   *   Run ID.
   * @param string $result
   *   One of created, updated, unchanged, failed or quarantined.
   * @param int $duplicates
   *   Potential duplicates flagged for the item.
   */
  public function recordProcessed(int $runId, string $result, int $duplicates = 0): void {
    $increments = ['processed' => 1, 'duplicates' => $duplicates];
    if (in_array($result, ['created', 'updated', 'unchanged', 'failed', 'quarantined'], TRUE)) {
      $increments[$result] = 1;
    }
    $this->runs->increment($runId, $increments);
    $run = $this->runs->load($runId);
    if ($run && $run['status'] === 'queued' && (int) $run['processed'] >= (int) $run['queued']) {
      $this->finalizeRun($runId);
    }
  }

  /**
   * Finalizes a run once its queue items are processed.
   */
  public function finalizeRun(int $runId): void {
    if (!$this->runs->transition($runId, 'queued', 'finalizing')) {
      // Another worker is finalizing (or already did).
      return;
    }
    $run = $this->runs->load($runId);
    $notes = [];
    try {
      $provider = $this->loadProvider($run['provider_id']);
      if ($run['complete_snapshot']) {
        $notes[] = $this->reconciliation->reconcile($runId, $provider)['message'];
      }
      $expired = $this->expiration->expire($provider->id());
      if ($expired) {
        $this->runs->increment($runId, ['expired' => count($expired)]);
      }
    }
    catch (\InvalidArgumentException) {
      // Upload runs or deleted providers: nothing to reconcile.
    }
    $run = $this->runs->load($runId);
    $status = ((int) $run['failed'] > 0 || (int) $run['quarantined'] > 0) ? 'completed_with_errors' : 'completed';
    $this->runs->update($runId, [
      'status' => $status,
      'finished' => $this->time->getCurrentTime(),
      'error' => trim(($run['error'] ?? '') . ' ' . implode(' ', array_filter($notes))) ?: NULL,
    ]);
    $run = $this->runs->load($runId);
    $this->audit->log('sync_complete', sprintf('Run %d %s: %d fetched, %d created, %d updated, %d unchanged, %d quarantined, %d failed, %d closed, %d expired.', $runId, $status, $run['fetched'], $run['created'], $run['updated'], $run['unchanged'], $run['quarantined'], $run['failed'], $run['closed'], $run['expired']), [], $run['provider_id'], $runId);
    $this->eventDispatcher->dispatch(new SyncCompletedEvent($run), HrflowJobEvents::SYNC_COMPLETED);
  }

  /**
   * Finalizes runs whose items were all processed (cron safety net).
   *
   * @return int
   *   Runs finalized.
   */
  public function finalizePendingRuns(): int {
    $finalized = 0;
    foreach ($this->runs->pendingRunIds() as $runId) {
      $run = $this->runs->load($runId);
      if ((int) $run['processed'] >= (int) $run['queued']) {
        $this->finalizeRun($runId);
        $finalized++;
      }
    }
    return $finalized;
  }

  /**
   * Runs scheduled synchronizations whose interval has elapsed.
   *
   * @return array<string, array>
   *   Runs keyed by provider ID.
   */
  public function syncDue(string $trigger = 'cron', ?string $forceMode = NULL): array {
    $results = [];
    $now = $this->time->getCurrentTime();
    foreach ($this->enabledProviders() as $provider) {
      $health = $this->health->get($provider->id());
      if ($health['next_attempt'] > $now) {
        continue;
      }
      $last = $this->runs->lastRun($provider->id(), ['queued', 'finalizing', 'completed', 'completed_with_errors', 'failed']);
      if ($forceMode === NULL && $last && ((int) $last['started'] + $provider->getSyncInterval() * 60) > $now) {
        continue;
      }
      $results[$provider->id()] = $this->sync($provider->id(), ['trigger' => $trigger, 'mode' => $forceMode]);
    }
    return $results;
  }

  /**
   * Queue depth for monitoring.
   */
  public function queueDepth(): int {
    return $this->queueFactory->get(JobRetryManager::QUEUE, TRUE)->numberOfItems();
  }

  /**
   * Records a failed fetch without touching existing jobs.
   */
  private function handleFetchFailure(JobProviderConfigInterface $provider, int $runId, ProviderException $e, FetchContext $context): void {
    $attempts = $this->health->get($provider->id())['consecutive_failures'] + 1;
    $next = $e->retryable ? $this->time->getCurrentTime() + $this->retries->delay($attempts, $e->retryAfter) : $this->time->getCurrentTime() + $provider->getSyncInterval() * 60;
    $this->runs->update($runId, [
      'status' => 'failed',
      'finished' => $this->time->getCurrentTime(),
      'http_status' => $e->httpStatus ?: $context->httpStatus,
      'response_time_ms' => $context->averageResponseTime(),
      'pages' => $context->pages,
      'complete_snapshot' => 0,
      'error' => mb_substr(Redactor::redact($e->getMessage()), 0, 2000),
    ]);
    $this->health->recordFailure($provider->id(), $e->getMessage(), $next);
    $this->quarantine->add($runId, $provider->id(), '', 'fetch_error', [$e->getMessage()], ['http_status' => $e->httpStatus, 'retryable' => $e->retryable, 'retry_after' => $e->retryAfter, 'pages_read' => $context->pages]);
    $this->audit->log('sync_failed', sprintf('Synchronization failed; existing jobs were left unchanged. %s', $e->getMessage()), ['retryable' => $e->retryable, 'next_attempt' => $next], $provider->id(), $runId, 'error');
    // Items already queued from earlier pages are still imported, but the
    // run is not a complete snapshot, so nothing is reconciled or closed.
    $run = $this->runs->load($runId);
    if ((int) $run['queued'] > 0) {
      // Count the fetch failure so the run ends "completed_with_errors".
      $this->runs->increment($runId, ['failed' => 1]);
      $this->runs->update($runId, ['status' => 'queued']);
    }
    else {
      $this->eventDispatcher->dispatch(new SyncCompletedEvent($run), HrflowJobEvents::SYNC_COMPLETED);
    }
  }

  /**
   * Marks existing identities as seen in this run (bulk, bounded).
   *
   * @param string $providerId
   *   Provider ID.
   * @param int $runId
   *   Run ID.
   * @param string[] $externalIds
   *   External IDs.
   * @param bool $dryRun
   *   Skip writes for dry runs.
   */
  private function markSeen(string $providerId, int $runId, array $externalIds, bool $dryRun): void {
    if ($dryRun || !$runId || !$externalIds) {
      return;
    }
    $this->database->update('hrflow_job_identity')
      ->fields(['last_run_id' => $runId, 'last_seen' => $this->time->getCurrentTime(), 'missing_since' => NULL])
      ->condition('provider_id', $providerId)
      ->condition('external_id', array_values(array_unique($externalIds)), 'IN')
      ->execute();
  }

  /**
   * Moves consumed inbox files to the archive.
   */
  private function archiveFiles(JobProviderInterface $adapter, FetchContext $context): void {
    if (method_exists($adapter, 'archive')) {
      $adapter->archive($context);
    }
  }

  /**
   * Import settings.
   */
  private function settings(): ImmutableConfig {
    return $this->configFactory->get('hrflow_job_import.settings');
  }

}
