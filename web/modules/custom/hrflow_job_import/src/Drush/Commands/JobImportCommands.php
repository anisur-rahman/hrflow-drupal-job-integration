<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Drush\Commands;

use Consolidation\OutputFormatters\StructuredData\RowsOfFields;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Queue\QueueFactory;
use Drupal\Core\Queue\QueueWorkerManagerInterface;
use Drupal\Core\Queue\SuspendQueueException;
use Drupal\hrflow_job_import\Provider\FetchContext;
use Drupal\hrflow_job_import\Provider\JobProviderManager;
use Drupal\hrflow_job_import\Service\JobExpirationManager;
use Drupal\hrflow_job_import\Service\JobNormalizer;
use Drupal\hrflow_job_import\Service\JobReconciliationManager;
use Drupal\hrflow_job_import\Service\JobRetryManager;
use Drupal\hrflow_job_import\Service\JobSyncManager;
use Drupal\hrflow_job_import\Service\JobValidator;
use Drupal\hrflow_job_import\Service\ProviderHealth;
use Drupal\hrflow_job_import\Service\SyncRunRepository;
use Drupal\hrflow_job_import\Service\SyncScheduler;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Drush commands for HRFlow job synchronization.
 */
final class JobImportCommands extends DrushCommands {

  public function __construct(
    private readonly JobSyncManager $syncManager,
    private readonly JobExpirationManager $expiration,
    private readonly JobReconciliationManager $reconciliation,
    private readonly JobRetryManager $retries,
    private readonly SyncRunRepository $runs,
    private readonly ProviderHealth $health,
    private readonly SyncScheduler $scheduler,
    private readonly JobProviderManager $providerManager,
    private readonly JobNormalizer $normalizer,
    private readonly JobValidator $validator,
    private readonly QueueFactory $queueFactory,
    private readonly QueueWorkerManagerInterface $queueWorkerManager,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Connection $database,
    private readonly ModuleHandlerInterface $moduleHandler,
  ) {
    parent::__construct();
  }

  /**
   * Factory.
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('hrflow_job_import.sync_manager'),
      $container->get('hrflow_job_import.expiration_manager'),
      $container->get('hrflow_job_import.reconciliation_manager'),
      $container->get('hrflow_job_import.retry_manager'),
      $container->get('hrflow_job_import.run_repository'),
      $container->get('hrflow_job_import.provider_health'),
      $container->get('hrflow_job_import.scheduler'),
      $container->get('plugin.manager.hrflow_job_provider'),
      $container->get('hrflow_job_import.normalizer'),
      $container->get('hrflow_job_import.validator'),
      $container->get('queue'),
      $container->get('plugin.manager.queue_worker'),
      $container->get('entity_type.manager'),
      $container->get('database'),
      $container->get('module_handler'),
    );
  }

  /**
   * Synchronize job providers.
   */
  #[CLI\Command(name: 'hrflow:jobs:sync', aliases: ['hjs'])]
  #[CLI\Option(name: 'source', description: 'Provider ID (or adapter ID such as usajobs) to synchronize; default all enabled providers.')]
  #[CLI\Option(name: 'dry-run', description: 'Fetch, normalize and validate only; report new/changed/unchanged/invalid counts.')]
  #[CLI\Option(name: 'mode', description: 'Override the provider mode: full or incremental.')]
  #[CLI\Option(name: 'process', description: 'Process the import queue after fetching (otherwise workers/cron do it).')]
  #[CLI\Option(name: 'force', description: 'Allow synchronizing a disabled provider.')]
  #[CLI\Usage(name: 'drush hrflow:jobs:sync --process', description: 'Synchronize every enabled provider and import the queued jobs.')]
  #[CLI\Usage(name: 'drush hrflow:jobs:sync --source=usajobs', description: 'Synchronize the USAJOBS provider(s).')]
  #[CLI\Usage(name: 'drush hrflow:jobs:sync --dry-run', description: 'Preview what would change for every provider without saving.')]
  #[CLI\Usage(name: 'drush hrflow:jobs:sync --source=internal_hr --mode=incremental', description: 'Incremental sync since the last checkpoint.')]
  public function sync(array $options = ['source' => NULL, 'dry-run' => FALSE, 'mode' => NULL, 'process' => FALSE, 'force' => FALSE]): RowsOfFields {
    if ($options['mode'] && !in_array($options['mode'], ['full', 'incremental'], TRUE)) {
      throw new \InvalidArgumentException('--mode must be full or incremental.');
    }
    $rows = [];
    foreach ($this->resolveProviders($options['source'], (bool) $options['force']) as $providerId) {
      $run = $this->syncManager->sync($providerId, ['trigger' => 'drush', 'dry_run' => (bool) $options['dry-run'], 'mode' => $options['mode'], 'force' => (bool) $options['force']]);
      $c = $run['classification'] ?? NULL;
      $rows[$providerId] = [
        'provider' => $providerId,
        'run' => $run['run_id'],
        'status' => $run['status'],
        'mode' => $run['mode'] . ($run['complete_snapshot'] ? ' (complete)' : ''),
        'fetched' => $run['fetched'],
        'queued' => $c ? '-' : $run['queued'],
        'new' => $c['new'] ?? '-',
        'changed' => $c['updated'] ?? '-',
        'unchanged' => $c['unchanged'] ?? '-',
        'invalid' => $run['quarantined'],
        'error' => mb_strimwidth((string) $run['error'], 0, 80, '…'),
      ];
    }
    if ($options['process'] && !$options['dry-run']) {
      $processed = $this->processQueue();
      $this->logger()->success(dt('Processed @n queue item(s).', ['@n' => $processed]));
      foreach ($rows as $providerId => $row) {
        $run = $this->runs->load((int) $row['run']);
        $rows[$providerId] = array_merge($row, ['status' => $run['status'], 'new' => $run['created'], 'changed' => $run['updated'], 'unchanged' => $run['unchanged']]);
      }
    }
    return new RowsOfFields($rows);
  }

  /**
   * Unpublish jobs whose closing date has passed.
   */
  #[CLI\Command(name: 'hrflow:jobs:expire')]
  #[CLI\Option(name: 'source', description: 'Limit to one provider ID.')]
  #[CLI\Usage(name: 'drush hrflow:jobs:expire', description: 'Expire overdue jobs from every provider.')]
  public function expire(array $options = ['source' => NULL]): void {
    $expired = $this->expiration->expire($options['source'] ?: NULL);
    $this->logger()->success(dt('Expired @n job(s).', ['@n' => count($expired)]));
  }

  /**
   * Provider health, last runs and queue status.
   */
  #[CLI\Command(name: 'hrflow:jobs:status', aliases: ['hjst'])]
  #[CLI\Usage(name: 'drush hrflow:jobs:status', description: 'Show providers, health and queue depth.')]
  #[CLI\FieldLabels(labels: ['provider' => 'Provider', 'enabled' => 'Enabled', 'mode' => 'Mode', 'health' => 'Health', 'last_run' => 'Last run', 'last_status' => 'Status', 'last_success' => 'Last success', 'jobs' => 'Active jobs', 'next' => 'Next attempt'])]
  public function status(array $options = ['format' => 'table']): RowsOfFields {
    $rows = [];
    $storage = $this->entityTypeManager->getStorage('hrflow_job_provider');
    foreach ($storage->loadMultiple() as $id => $provider) {
      $health = $this->health->get($id);
      $last = $this->runs->lastRun($id);
      $rows[$id] = [
        'provider' => $id,
        'enabled' => $provider->status() ? 'yes' : 'no',
        'mode' => $provider->getImportMode(),
        'health' => $health['status'],
        'last_run' => $last ? '#' . $last['run_id'] . ' ' . date('Y-m-d H:i', (int) $last['started']) : '-',
        'last_status' => $last['status'] ?? '-',
        'last_success' => $health['last_success'] ? date('Y-m-d H:i', $health['last_success']) : '-',
        'jobs' => $this->database->select('hrflow_job_identity', 'i')->condition('provider_id', $id)->condition('status', 'active')->countQuery()->execute()->fetchField(),
        'next' => $health['next_attempt'] ? date('Y-m-d H:i', $health['next_attempt']) : '-',
      ];
    }
    $this->io()->text(dt('Queue: @q item(s) waiting, @r awaiting retry. Next scheduled fetch: @next.', [
      '@q' => $this->syncManager->queueDepth(),
      '@r' => $this->retries->pendingCount(),
      '@next' => date('Y-m-d H:i', $this->scheduler->nextRun('fetch')),
    ]));
    return new RowsOfFields($rows);
  }

  /**
   * Release due retries and re-queue dead-lettered records.
   */
  #[CLI\Command(name: 'hrflow:jobs:retry-failed')]
  #[CLI\Option(name: 'process', description: 'Process the queue afterwards.')]
  #[CLI\Usage(name: 'drush hrflow:jobs:retry-failed --process', description: 'Retry every dead letter now.')]
  public function retryFailed(array $options = ['process' => FALSE]): void {
    $released = $this->retries->releaseDue();
    $requeued = $this->retries->retryQuarantined();
    $this->logger()->success(dt('Released @r due retr(ies); re-queued @d dead letter(s).', ['@r' => $released, '@d' => $requeued]));
    if ($options['process']) {
      $this->logger()->success(dt('Processed @n queue item(s).', ['@n' => $this->processQueue()]));
    }
  }

  /**
   * Reconcile missing jobs against the last complete snapshot.
   */
  #[CLI\Command(name: 'hrflow:jobs:reconcile')]
  #[CLI\Option(name: 'source', description: 'Provider ID; default all enabled providers.')]
  #[CLI\Option(name: 'fetch', description: 'Take a fresh full snapshot first (recommended).')]
  #[CLI\Usage(name: 'drush hrflow:jobs:reconcile --fetch', description: 'Full snapshot of every provider, then reconcile.')]
  public function reconcile(array $options = ['source' => NULL, 'fetch' => FALSE]): void {
    foreach ($this->resolveProviders($options['source'], FALSE) as $providerId) {
      if ($options['fetch']) {
        $this->syncManager->sync($providerId, ['trigger' => 'drush', 'mode' => 'full']);
        $this->processQueue();
        $this->logger()->notice(dt('@p: fresh snapshot processed (reconciliation runs automatically on completion).', ['@p' => $providerId]));
        continue;
      }
      $last = $this->runs->lastRun($providerId, ['completed', 'completed_with_errors']);
      if (!$last || !$last['complete_snapshot']) {
        $this->logger()->warning(dt('@p: no complete snapshot available; skipped.', ['@p' => $providerId]));
        continue;
      }
      $result = $this->reconciliation->reconcile((int) $last['run_id'], $this->syncManager->loadProvider($providerId));
      $this->logger()->notice(dt('@p: @msg', ['@p' => $providerId, '@msg' => $result['message']]));
    }
  }

  /**
   * Validate a provider feed or file without importing.
   */
  #[CLI\Command(name: 'hrflow:jobs:validate')]
  #[CLI\Option(name: 'source', description: 'Provider ID whose adapter is used.')]
  #[CLI\Option(name: 'file', description: 'Local JSON/CSV file to validate instead of fetching.')]
  #[CLI\Option(name: 'show-valid', description: 'Also list valid records.')]
  #[CLI\Usage(name: 'drush hrflow:jobs:validate --source=usajobs_federal --file=data/invalid-jobs.json', description: 'Explain why records in a file would be rejected.')]
  #[CLI\Usage(name: 'drush hrflow:jobs:validate --source=greenhouse_enterprise', description: 'Validate the live (mock) feed.')]
  public function validate(array $options = ['source' => NULL, 'file' => NULL, 'show-valid' => FALSE]): RowsOfFields {
    if (!$options['source']) {
      throw new \InvalidArgumentException('--source is required.');
    }
    $provider = $this->syncManager->loadProvider($options['source']);
    $adapter = $this->providerManager->createForProvider($provider);
    if ($options['file']) {
      $path = realpath($options['file']) ?: realpath(DRUPAL_ROOT . '/../' . $options['file']);
      if (!$path || !is_readable($path)) {
        throw new \InvalidArgumentException('File not found: ' . $options['file']);
      }
      $records = $adapter->readFile($path);
    }
    else {
      $records = $adapter->fetch(new FetchContext('full', NULL, TRUE, $provider->getMaxPages()));
    }
    $rows = [];
    $valid = $invalid = 0;
    foreach ($records as $i => $raw) {
      $result = $this->normalizer->normalize($adapter, $raw);
      $errors = $result['errors'] ?: $this->validator->validate($result['job'], $provider->getAllowedApplyDomains());
      $errors ? $invalid++ : $valid++;
      if ($errors || $options['show-valid']) {
        $rows[] = ['#' => $i, 'external_id' => $result['job']['external_id'] ?: '(none)', 'valid' => $errors ? 'no' : 'yes', 'errors' => implode('; ', $errors)];
      }
    }
    $this->logger()->notice(dt('@valid valid, @invalid invalid record(s).', ['@valid' => $valid, '@invalid' => $invalid]));
    return new RowsOfFields($rows);
  }

  /**
   * Create any missing canonical taxonomy terms.
   */
  #[CLI\Command(name: 'hrflow:jobs:seed-terms')]
  public function seedTerms(): void {
    $this->moduleHandler->loadInclude('hrflow_job_core', 'install');
    $this->logger()->success(dt('Created @n canonical term(s).', ['@n' => hrflow_job_core_seed_canonical_terms()]));
  }

  /**
   * Run the integration scheduler once (what cron does).
   */
  #[CLI\Command(name: 'hrflow:jobs:cron')]
  public function cron(): void {
    $this->io()->text(json_encode($this->scheduler->run(), JSON_PRETTY_PRINT));
  }

  /**
   * Drains the import queue in this process.
   */
  private function processQueue(int $timeLimit = 600): int {
    $queue = $this->queueFactory->get(JobRetryManager::QUEUE, TRUE);
    $worker = $this->queueWorkerManager->createInstance(JobRetryManager::QUEUE);
    $end = time() + $timeLimit;
    $count = 0;
    while (time() < $end && ($item = $queue->claimItem(120))) {
      try {
        $worker->processItem($item->data);
        $queue->deleteItem($item);
        $count++;
      }
      catch (SuspendQueueException $e) {
        $queue->releaseItem($item);
        $this->logger()->error($e->getMessage());
        break;
      }
      catch (\Throwable $e) {
        $queue->releaseItem($item);
        $this->logger()->error($e->getMessage());
      }
    }
    $this->syncManager->finalizePendingRuns();
    return $count;
  }

  /**
   * Provider IDs matching --source (provider ID or adapter ID).
   *
   * @return string[]
   *   Provider IDs.
   */
  private function resolveProviders(?string $source, bool $force): array {
    $storage = $this->entityTypeManager->getStorage('hrflow_job_provider');
    if ($source) {
      if ($storage->load($source)) {
        return [$source];
      }
      $matches = array_keys(array_filter($storage->loadMultiple(), fn($p) => $p->getPluginId() === $source && ($force || $p->status())));
      if (!$matches) {
        throw new \InvalidArgumentException(sprintf('No provider or enabled adapter named "%s".', $source));
      }
      return $matches;
    }
    return array_keys($this->syncManager->enabledProviders());
  }

}
