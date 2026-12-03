<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Batch;

use Drupal\hrflow_job_import\Provider\JobProviderInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\DependencyInjection\DependencySerializationTrait;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\hrflow_job_import\Provider\JobProviderManager;
use Drupal\hrflow_job_import\Service\JobImporter;
use Drupal\hrflow_job_import\Service\JobSyncManager;
use Drupal\hrflow_job_import\Service\SyncRunRepository;
use Drupal\hrflow_job_import\Exception\TransientImportException;

/**
 * Batch API import of an uploaded JSON/CSV file with bounded memory.
 *
 * Step 1 streams the upload into an NDJSON work file (one raw record per
 * line). Step 2 processes it in slices of batch_size records, resuming by
 * byte offset, so each HTTP request handles a fixed amount of work no
 * matter how large the file is. Manual uploads never trigger
 * reconciliation; they cannot close jobs that are absent from the file.
 */
final class FileImportBatch {

  use DependencySerializationTrait;
  use StringTranslationTrait;

  public function __construct(
    private readonly JobSyncManager $syncManager,
    private readonly JobImporter $importer,
    private readonly SyncRunRepository $runs,
    private readonly JobProviderManager $providerManager,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FileSystemInterface $fileSystem,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Builds the batch definition.
   */
  public function build(string $providerId, string $uri, bool $dryRun): array {
    $runId = $this->runs->create($providerId, 'upload', 'partial', $dryRun);
    return [
      'title' => $dryRun ? $this->t('Dry-run of uploaded job file') : $this->t('Importing uploaded job file'),
      'init_message' => $this->t('Reading file…'),
      'progress_message' => $this->t('Processed @current of @total steps.'),
      'error_message' => $this->t('The import encountered an error. Existing jobs were not removed.'),
      'operations' => [
        [[static::class, 'opSplit'], [$providerId, $uri, $runId]],
        [[static::class, 'opProcess'], [$providerId, $runId, $dryRun]],
      ],
      'finished' => [static::class, 'finished'],
    ];
  }

  /**
   * Batch operation: stream the upload into an NDJSON work file.
   */
  public static function opSplit(string $providerId, string $uri, int $runId, array &$context): void {
    $self = \Drupal::service('hrflow_job_import.batch_import');
    $adapter = $self->adapter($providerId);
    $work = $self->fileSystem->realpath('private://hrflow/tmp') . '/upload-' . $runId . '.ndjson';
    $out = fopen($work, 'wb');
    $count = 0;
    foreach ($adapter->readFile((string) $self->fileSystem->realpath($uri)) as $raw) {
      fwrite($out, json_encode($raw, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
      $count++;
    }
    fclose($out);
    $context['results'] += ['run_id' => $runId, 'work' => $work, 'total' => $count, 'uri' => $uri];
    $context['message'] = t('Found @count record(s).', ['@count' => $count]);
  }

  /**
   * Batch operation: normalize, validate and import one slice per request.
   */
  public static function opProcess(string $providerId, int $runId, bool $dryRun, array &$context): void {
    $self = \Drupal::service('hrflow_job_import.batch_import');
    $adapter = $self->adapter($providerId);
    $sandbox = &$context['sandbox'];
    $sandbox += ['offset' => 0, 'done' => 0];
    $size = max(1, (int) $self->configFactory->get('hrflow_job_import.settings')->get('batch_size'));
    $handle = fopen($context['results']['work'], 'rb');
    fseek($handle, $sandbox['offset']);
    $records = [];
    while (count($records) < $size && ($line = fgets($handle)) !== FALSE) {
      $records[] = json_decode($line, TRUE);
    }
    $sandbox['offset'] = ftell($handle);
    fclose($handle);

    $classification = $context['results']['classification'] ?? [];
    $self->syncManager->processRecords($adapter, $records, $runId, $dryRun, $classification, static function (array $job) use ($self, $runId): void {
      try {
        $outcome = $self->importer->import($job, $runId);
        $self->syncManager->recordProcessed($runId, $outcome['result'], $outcome['duplicates']);
      }
      catch (TransientImportException) {
        // Retry once synchronously, then count as failed.
        try {
          $outcome = $self->importer->import($job, $runId);
          $self->syncManager->recordProcessed($runId, $outcome['result'], $outcome['duplicates']);
        }
        catch (\Throwable) {
          $self->syncManager->recordProcessed($runId, 'failed');
        }
      }
    });
    $context['results']['classification'] = $classification;
    $sandbox['done'] += count($records);
    $total = max(1, (int) $context['results']['total']);
    $context['finished'] = $records && $sandbox['done'] < $total ? $sandbox['done'] / $total : 1;
    $context['message'] = t('Processed @done of @total record(s).', ['@done' => $sandbox['done'], '@total' => $total]);
  }

  /**
   * Batch finished callback.
   */
  public static function finished(bool $success, array $results, array $operations): void {
    $self = \Drupal::service('hrflow_job_import.batch_import');
    $runId = (int) ($results['run_id'] ?? 0);
    if (!empty($results['work'])) {
      @unlink($results['work']);
    }
    if (!$runId) {
      return;
    }
    $run = $self->runs->load($runId);
    if ($run['dry_run']) {
      $c = $results['classification'] ?? [];
      $self->runs->update($runId, ['status' => 'completed', 'finished' => time(), 'created' => $c['new'] ?? 0, 'updated' => $c['updated'] ?? 0, 'unchanged' => $c['unchanged'] ?? 0]);
      \Drupal::messenger()->addStatus(t('Dry run complete: @new new, @updated changed, @unchanged unchanged, @invalid invalid. Nothing was saved.', [
        '@new' => $c['new'] ?? 0,
        '@updated' => $c['updated'] ?? 0,
        '@unchanged' => $c['unchanged'] ?? 0,
        '@invalid' => $run['quarantined'],
      ]));
      return;
    }
    $self->runs->update($runId, ['status' => 'queued']);
    $self->syncManager->finalizeRun($runId);
    $run = $self->runs->load($runId);
    $messenger = \Drupal::messenger();
    $success ? $messenger->addStatus(t('Import run @run: @created created, @updated updated, @unchanged unchanged, @invalid quarantined, @failed failed.', [
      '@run' => $runId,
      '@created' => $run['created'],
      '@updated' => $run['updated'],
      '@unchanged' => $run['unchanged'],
      '@invalid' => $run['quarantined'],
      '@failed' => $run['failed'],
    ])) : $messenger->addError(t('The import did not finish. Review the synchronization history.'));
  }

  /**
   * Adapter for a provider.
   */
  public function adapter(string $providerId): JobProviderInterface {
    return $this->providerManager->createForProvider($this->syncManager->loadProvider($providerId));
  }

}
