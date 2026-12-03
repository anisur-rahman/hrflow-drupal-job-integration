<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\hrflow_job_import\Entity\JobProviderConfigInterface;
use Drupal\hrflow_job_import\Provider\JobProviderManager;
use Drupal\hrflow_job_import\Service\AuditLogger;
use Drupal\hrflow_job_import\Service\JobReconciliationManager;
use Drupal\hrflow_job_import\Service\JobSyncManager;
use Drupal\hrflow_job_import\Service\SyncRunRepository;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Manual synchronize / test connection / reconcile for one provider.
 */
final class ProviderOperationForm extends FormBase {

  public function __construct(
    private readonly JobSyncManager $syncManager,
    private readonly JobProviderManager $providerManager,
    private readonly JobReconciliationManager $reconciliation,
    private readonly SyncRunRepository $runs,
    private readonly AuditLogger $audit,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('hrflow_job_import.sync_manager'),
      $container->get('plugin.manager.hrflow_job_provider'),
      $container->get('hrflow_job_import.reconciliation_manager'),
      $container->get('hrflow_job_import.run_repository'),
      $container->get('hrflow_job_import.audit'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'hrflow_job_import_provider_operation';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?JobProviderConfigInterface $hrflow_job_provider = NULL, string $operation = 'sync'): array {
    $form_state->set('provider', $hrflow_job_provider->id());
    $form_state->set('operation', $operation);
    $label = $hrflow_job_provider->label();
    $form['#title'] = match ($operation) {
      'test' => $this->t('Test connection: @label', ['@label' => $label]),
      'reconcile' => $this->t('Reconcile missing jobs: @label', ['@label' => $label]),
      default => $this->t('Synchronize: @label', ['@label' => $label]),
    };
    if ($operation === 'sync') {
      $form['mode'] = [
        '#type' => 'radios',
        '#title' => $this->t('Mode'),
        '#options' => [
          'default' => $this->t('Provider default (@mode)', ['@mode' => $hrflow_job_provider->getImportMode()]),
          'full' => $this->t('Full snapshot'),
          'incremental' => $this->t('Incremental'),
        ],
        '#default_value' => 'default',
      ];
      $form['dry_run'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Dry run'),
        '#description' => $this->t('Fetch, normalize and validate, then report new/changed/unchanged/invalid counts without saving anything.'),
      ];
      $form['process_now'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Process queued items immediately'),
        '#description' => $this->t('Otherwise queue workers or cron import the jobs asynchronously.'),
        '#default_value' => TRUE,
      ];
    }
    elseif ($operation === 'reconcile') {
      $last = $this->runs->lastRun($hrflow_job_provider->id(), ['completed', 'completed_with_errors']);
      $form['info'] = [
        '#markup' => '<p>' . ($last && $last['complete_snapshot']
          ? $this->t('Reconcile against run @run (complete snapshot, @count records). Jobs missing for longer than the @hours hour grace period are closed. Reconciliation aborts if an unusually large share of jobs is missing.', ['@run' => $last['run_id'], '@count' => $last['fetched'], '@hours' => $hrflow_job_provider->getGracePeriodHours()])
          : $this->t('There is no completed full snapshot to reconcile against. Run a full synchronization first.')) . '</p>',
      ];
      $form_state->set('run', $last && $last['complete_snapshot'] ? (int) $last['run_id'] : 0);
    }
    else {
      $form['info'] = ['#markup' => '<p>' . $this->t('Authenticates and requests the first page only. Nothing is imported.') . '</p>'];
    }
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => match ($operation) {
        'test' => $this->t('Test connection'),
        'reconcile' => $this->t('Reconcile now'),
        default => $this->t('Synchronize now'),
      },
      '#button_type' => 'primary',
      '#disabled' => $operation === 'reconcile' && !$form_state->get('run'),
    ];
    $form['actions']['cancel'] = ['#type' => 'link', '#title' => $this->t('Back to providers'), '#url' => Url::fromRoute('entity.hrflow_job_provider.collection')];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $providerId = $form_state->get('provider');
    $provider = $this->syncManager->loadProvider($providerId);
    switch ($form_state->get('operation')) {
      case 'test':
        $result = $this->providerManager->createForProvider($provider)->testConnection();
        $this->audit->log('connection_test', $result->message, ['success' => $result->success, 'http_status' => $result->httpStatus], $providerId);
        $message = $this->t('@message (HTTP @status, @ms ms)', ['@message' => $result->message, '@status' => $result->httpStatus ?: 'n/a', '@ms' => $result->responseTimeMs]);
        $result->success ? $this->messenger()->addStatus($message) : $this->messenger()->addError($message);
        return;

      case 'reconcile':
        $result = $this->reconciliation->reconcile((int) $form_state->get('run'), $provider);
        $result['status'] === 'reconciled' ? $this->messenger()->addStatus($result['message']) : $this->messenger()->addWarning($result['message']);
        return;
    }
    $mode = $form_state->getValue('mode');
    $run = $this->syncManager->sync($providerId, [
      'trigger' => 'manual',
      'dry_run' => (bool) $form_state->getValue('dry_run'),
      'mode' => $mode === 'default' ? NULL : $mode,
      'force' => TRUE,
    ]);
    if ($run['dry_run']) {
      $c = $run['classification'] ?? [];
      $this->messenger()->addStatus($this->t('Dry run: @fetched fetched, @new new, @updated changed, @unchanged unchanged, @invalid invalid, @dup duplicates in feed. Nothing was saved.', [
        '@fetched' => $run['fetched'],
        '@new' => $c['new'] ?? 0,
        '@updated' => $c['updated'] ?? 0,
        '@unchanged' => $c['unchanged'] ?? 0,
        '@invalid' => $run['quarantined'],
        '@dup' => $run['duplicates'],
      ]));
      return;
    }
    if ($run['status'] === 'failed') {
      $this->messenger()->addError($this->t('Synchronization failed: @error Existing jobs were not changed.', ['@error' => $run['error']]));
      return;
    }
    if ($form_state->getValue('process_now') && $run['status'] === 'queued') {
      batch_set([
        'title' => $this->t('Importing queued jobs'),
        'operations' => [[[static::class, 'processQueue'], [(int) $run['run_id']]]],
        'finished' => [static::class, 'processFinished'],
      ]);
    }
    $this->messenger()->addStatus($this->t('Run @run: @fetched records fetched, @queued queued, @invalid quarantined.', ['@run' => $run['run_id'], '@fetched' => $run['fetched'], '@queued' => $run['queued'], '@invalid' => $run['quarantined']]));
    $form_state->setRedirect('hrflow_job_import.history_run', ['run_id' => $run['run_id']]);
  }

  /**
   * Batch operation: drain the import queue in time-boxed slices.
   */
  public static function processQueue(int $runId, array &$context): void {
    $queue = \Drupal::queue('hrflow_job_import', TRUE);
    $worker = \Drupal::service('plugin.manager.queue_worker')->createInstance('hrflow_job_import');
    $end = microtime(TRUE) + 5;
    while (microtime(TRUE) < $end && ($item = $queue->claimItem(60))) {
      try {
        $worker->processItem($item->data);
        $queue->deleteItem($item);
      }
      catch (\Throwable $e) {
        $queue->releaseItem($item);
        break;
      }
    }
    $remaining = $queue->numberOfItems();
    $context['sandbox']['initial'] ??= max(1, $remaining + 1);
    $context['finished'] = $remaining === 0 ? 1 : min(0.99, 1 - $remaining / $context['sandbox']['initial']);
    $context['results']['run'] = $runId;
    $context['message'] = t('@remaining item(s) remaining in the queue.', ['@remaining' => $remaining]);
  }

  /**
   * Batch finished callback.
   */
  public static function processFinished(bool $success, array $results): void {
    $run = \Drupal::service('hrflow_job_import.run_repository')->load((int) ($results['run'] ?? 0));
    if ($run) {
      \Drupal::messenger()->addStatus(t('Run @run is @status: @created created, @updated updated, @unchanged unchanged, @failed failed, @closed closed, @expired expired.', [
        '@run' => $run['run_id'],
        '@status' => $run['status'],
        '@created' => $run['created'],
        '@updated' => $run['updated'],
        '@unchanged' => $run['unchanged'],
        '@failed' => $run['failed'],
        '@closed' => $run['closed'],
        '@expired' => $run['expired'],
      ]));
    }
  }

}
