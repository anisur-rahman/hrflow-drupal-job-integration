<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Plugin\QueueWorker;

use Drupal\Core\Database\DatabaseException;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Queue\Attribute\QueueWorker;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\Core\Queue\SuspendQueueException;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\hrflow_job_import\Exception\TransientImportException;
use Drupal\hrflow_job_import\Service\JobImporter;
use Drupal\hrflow_job_import\Service\JobRetryManager;
use Drupal\hrflow_job_import\Service\JobSyncManager;
use Drupal\hrflow_job_import\Service\JobValidator;
use Drupal\hrflow_job_import\Service\QuarantineRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Imports one canonical job per queue item.
 *
 * Every item ends in exactly one terminal state (created, updated,
 * unchanged, quarantined or failed/dead-lettered) that is counted on the
 * run; temporary failures are parked for an exponential-backoff retry
 * instead of being lost. The database queue's lease (expire) protects
 * items claimed by a worker that crashes.
 */
#[QueueWorker(
  id: 'hrflow_job_import',
  title: new TranslatableMarkup('HRFlow job import'),
  cron: ['time' => 60],
)]
final class JobImportWorker extends QueueWorkerBase implements ContainerFactoryPluginInterface {

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    private readonly JobImporter $importer,
    private readonly JobValidator $validator,
    private readonly JobSyncManager $syncManager,
    private readonly JobRetryManager $retries,
    private readonly QuarantineRepository $quarantine,
    private readonly LoggerInterface $logger,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('hrflow_job_import.importer'),
      $container->get('hrflow_job_import.validator'),
      $container->get('hrflow_job_import.sync_manager'),
      $container->get('hrflow_job_import.retry_manager'),
      $container->get('hrflow_job_import.quarantine'),
      $container->get('logger.channel.hrflow_job_import'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function processItem($data): void {
    if (!is_array($data) || empty($data['job']) || empty($data['provider_id'])) {
      $this->logger->error('Discarded malformed HRFlow queue item.');
      return;
    }
    $runId = (int) ($data['run_id'] ?? 0);
    $job = $data['job'];

    if (!empty($data['revalidate'])) {
      $allowed = [];
      try {
        $allowed = $this->syncManager->loadProvider($data['provider_id'])->getAllowedApplyDomains();
      }
      catch (\InvalidArgumentException) {
        // Provider deleted: validate without a domain allowlist.
      }
      if ($errors = $this->validator->validate($job, $allowed)) {
        $this->quarantine->add($runId, $data['provider_id'], (string) ($job['external_id'] ?? ''), 'invalid', $errors, $job, (int) ($data['attempt'] ?? 0));
        return;
      }
    }

    try {
      $outcome = $this->importer->import($job, $runId);
      if (!empty($data['manual_retry'])) {
        $this->quarantine->setStatus([(int) $data['manual_retry']], 'resolved');
      }
      $this->complete($data, $outcome['result'], $outcome['duplicates']);
    }
    catch (TransientImportException $e) {
      $this->retryOrFail($data, $e->getMessage());
    }
    catch (DatabaseException $e) {
      // Database trouble affects every item: retry this one later and stop
      // processing the queue for this cron run.
      $this->retryOrFail($data, 'Database error: ' . $e->getMessage());
      throw new SuspendQueueException('Database error while importing jobs; queue suspended.', 0, $e);
    }
    catch (\Throwable $e) {
      $this->logger->error('Job @id failed permanently: @message', ['@id' => $job['external_id'] ?? '?', '@message' => $e->getMessage()]);
      $this->quarantine->add($runId, $data['provider_id'], (string) ($job['external_id'] ?? ''), 'dead_letter', [$e->getMessage()], $job, (int) ($data['attempt'] ?? 0));
      $this->complete($data, 'failed');
    }
  }

  /**
   * Schedules a retry; counts the item as failed when dead-lettered.
   */
  private function retryOrFail(array $data, string $error): void {
    if (!$this->retries->scheduleRetry($data, $error)) {
      $this->complete($data, 'failed');
    }
  }

  /**
   * Records a terminal outcome on the run.
   */
  private function complete(array $data, string $result, int $duplicates = 0): void {
    // Manual retries of old runs must not change that run's totals twice.
    if (!empty($data['run_id']) && empty($data['manual_retry'])) {
      $this->syncManager->recordProcessed((int) $data['run_id'], $result, $duplicates);
    }
  }

}
