<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Form;

use Drupal\Core\Database\Connection;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\hrflow_job_import\Service\AuditLogger;
use Drupal\hrflow_job_import\Service\JobRetryManager;
use Drupal\hrflow_job_import\Service\JobSyncManager;
use Drupal\hrflow_job_import\Service\QuarantineRepository;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Queue monitoring and manual operations.
 */
final class QueueForm extends FormBase {

  public function __construct(
    private readonly JobSyncManager $syncManager,
    private readonly JobRetryManager $retries,
    private readonly QuarantineRepository $quarantine,
    private readonly Connection $database,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly AuditLogger $audit,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('hrflow_job_import.sync_manager'),
      $container->get('hrflow_job_import.retry_manager'),
      $container->get('hrflow_job_import.quarantine'),
      $container->get('database'),
      $container->get('date.formatter'),
      $container->get('hrflow_job_import.audit'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'hrflow_job_import_queue';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    // The core queue table is created lazily on first use.
    $leased = $this->database->schema()->tableExists('queue')
      ? (int) $this->database->select('queue', 'q')->condition('name', JobRetryManager::QUEUE)->condition('expire', 0, '>')->countQuery()->execute()->fetchField()
      : 0;
    $nextRetry = $this->database->select('hrflow_job_retry', 'r')->fields('r', ['available_at'])->orderBy('available_at')->range(0, 1)->execute()->fetchField();
    $rows = [
      [$this->t('Items waiting in the import queue'), $this->syncManager->queueDepth()],
      [$this->t('Items currently leased by a worker'), $leased],
      [$this->t('Items waiting for a backoff retry'), $this->retries->pendingCount()],
      [$this->t('Next retry due'), $nextRetry ? $this->dateFormatter->format((int) $nextRetry, 'short') : '—'],
      [$this->t('Open dead letters'), $this->quarantine->count(['status' => 'open', 'type' => 'dead_letter'])],
      [$this->t('Runs waiting for queue completion'), count(array_filter($this->runningRuns()))],
    ];
    $form['status'] = [
      '#type' => 'table',
      '#caption' => $this->t('Queue status'),
      '#header' => [$this->t('Metric'), $this->t('Value')],
      '#rows' => $rows,
    ];
    $form['help'] = ['#markup' => '<p>' . $this->t('Workers: <code>drush queue:run hrflow_job_import --time-limit=240</code>. Several workers can run concurrently; per-job locks and the identity table prevent duplicates.') . '</p>'];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['run'] = ['#type' => 'submit', '#value' => $this->t('Process queue now'), '#name' => 'run', '#button_type' => 'primary'];
    $form['actions']['release'] = ['#type' => 'submit', '#value' => $this->t('Release due retries'), '#name' => 'release'];
    $form['actions']['retry_dead'] = ['#type' => 'submit', '#value' => $this->t('Retry dead letters'), '#name' => 'retry_dead'];
    $form['actions']['finalize'] = ['#type' => 'submit', '#value' => $this->t('Finalize completed runs'), '#name' => 'finalize'];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $action = $form_state->getTriggeringElement()['#name'];
    $this->audit->log('queue_' . $action, 'Queue operation: ' . $action);
    switch ($action) {
      case 'run':
        batch_set([
          'title' => $this->t('Processing the job import queue'),
          'operations' => [[[ProviderOperationForm::class, 'processQueue'], [0]]],
          'finished' => [static::class, 'finished'],
        ]);
        break;

      case 'release':
        $this->messenger()->addStatus($this->t('Released @n retry item(s) into the queue.', ['@n' => $this->retries->releaseDue()]));
        break;

      case 'retry_dead':
        $this->messenger()->addStatus($this->t('Re-queued @n dead letter(s).', ['@n' => $this->retries->retryQuarantined()]));
        break;

      case 'finalize':
        $this->messenger()->addStatus($this->t('Finalized @n run(s).', ['@n' => $this->syncManager->finalizePendingRuns()]));
        break;
    }
  }

  /**
   * Batch finished callback.
   */
  public static function finished(bool $success): void {
    \Drupal::service('hrflow_job_import.sync_manager')->finalizePendingRuns();
    \Drupal::messenger()->addStatus(t('Queue processed.'));
  }

  /**
   * Runs in "queued" status.
   *
   * @return int[]
   *   Run IDs.
   */
  private function runningRuns(): array {
    return $this->database->select('hrflow_job_sync_run', 'r')->fields('r', ['run_id'])->condition('status', 'queued')->execute()->fetchCol();
  }

}
