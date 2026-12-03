<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Form;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Pager\PagerManagerInterface;
use Drupal\Core\Url;
use Drupal\hrflow_job_import\Service\AuditLogger;
use Drupal\hrflow_job_import\Service\JobRetryManager;
use Drupal\hrflow_job_import\Service\QuarantineRepository;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Quarantined records, dead letters and fetch failures with bulk actions.
 */
final class ErrorsForm extends FormBase {

  private const PER_PAGE = 50;

  public function __construct(
    private readonly QuarantineRepository $quarantine,
    private readonly JobRetryManager $retries,
    private readonly PagerManagerInterface $pagerManager,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly AuditLogger $audit,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('hrflow_job_import.quarantine'),
      $container->get('hrflow_job_import.retry_manager'),
      $container->get('pager.manager'),
      $container->get('date.formatter'),
      $container->get('hrflow_job_import.audit'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'hrflow_job_import_errors';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $request = $this->getRequest()->query;
    $filters = [
      'status' => $request->get('status', 'open'),
      'type' => $request->get('type', ''),
      'provider_id' => $request->get('provider', ''),
    ];
    $form['filters'] = [
      '#type' => 'details',
      '#title' => $this->t('Filter'),
      '#open' => TRUE,
      '#attributes' => ['class' => ['container-inline']],
    ];
    $form['filters']['status'] = ['#type' => 'select', '#title' => $this->t('Status'), '#options' => ['' => $this->t('- Any -'), 'open' => $this->t('Open'), 'retried' => $this->t('Retried'), 'resolved' => $this->t('Resolved'), 'dismissed' => $this->t('Dismissed')], '#default_value' => $filters['status']];
    $form['filters']['type'] = ['#type' => 'select', '#title' => $this->t('Type'), '#options' => ['' => $this->t('- Any -'), 'invalid' => $this->t('Invalid record'), 'dead_letter' => $this->t('Dead letter'), 'fetch_error' => $this->t('Fetch error')], '#default_value' => $filters['type']];
    $form['filters']['provider'] = ['#type' => 'textfield', '#title' => $this->t('Provider ID'), '#size' => 20, '#default_value' => $filters['provider_id']];
    $form['filters']['apply'] = ['#type' => 'submit', '#value' => $this->t('Filter'), '#submit' => ['::filter'], '#limit_validation_errors' => [['status'], ['type'], ['provider']]];

    $total = $this->quarantine->count($filters);
    $page = $this->pagerManager->createPager($total, self::PER_PAGE)->getCurrentPage();
    $options = [];
    foreach ($this->quarantine->list($filters, self::PER_PAGE, $page * self::PER_PAGE) as $row) {
      $options[$row['id']] = [
        'created' => $this->dateFormatter->format((int) $row['created'], 'short'),
        'provider' => $row['provider_id'],
        'external_id' => $row['external_id'] ?: '—',
        'type' => $row['type'],
        'reason' => ['data' => ['#markup' => nl2br(htmlspecialchars(mb_strimwidth((string) $row['reason'], 0, 300, '…')))]],
        'status' => $row['status'],
        'details' => ['data' => ['#type' => 'link', '#title' => $this->t('View'), '#url' => Url::fromRoute('hrflow_job_import.error_detail', ['id' => $row['id']])]],
      ];
    }
    $form['table'] = [
      '#type' => 'tableselect',
      '#caption' => $this->t('@total record(s). Payloads are redacted.', ['@total' => $total]),
      '#header' => [
        'created' => $this->t('Date'),
        'provider' => $this->t('Provider'),
        'external_id' => $this->t('External ID'),
        'type' => $this->t('Type'),
        'reason' => $this->t('Reason'),
        'status' => $this->t('Status'),
        'details' => $this->t('Details'),
      ],
      '#options' => $options,
      '#empty' => $this->t('No failed or quarantined records.'),
      '#access' => TRUE,
    ];
    $form['pager'] = ['#type' => 'pager'];
    $canManage = $this->currentUser()->hasPermission('manage hrflow job errors');
    $form['actions'] = ['#type' => 'actions', '#access' => $canManage];
    $form['actions']['retry'] = ['#type' => 'submit', '#value' => $this->t('Retry selected'), '#name' => 'retry'];
    $form['actions']['dismiss'] = ['#type' => 'submit', '#value' => $this->t('Dismiss selected'), '#name' => 'dismiss'];
    $form['actions']['retry_all'] = ['#type' => 'submit', '#value' => $this->t('Retry all dead letters'), '#name' => 'retry_all'];
    return $form;
  }

  /**
   * Filter submit: redirect with query parameters.
   */
  public function filter(array &$form, FormStateInterface $form_state): void {
    $form_state->setRedirect('hrflow_job_import.errors', [], [
      'query' => array_filter([
        'status' => $form_state->getValue('status'),
        'type' => $form_state->getValue('type'),
        'provider' => $form_state->getValue('provider'),
      ]),
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('manage hrflow job errors')) {
      return;
    }
    $selected = array_map('intval', array_keys(array_filter((array) $form_state->getValue('table'))));
    $action = $form_state->getTriggeringElement()['#name'];
    if ($action === 'retry_all') {
      $count = $this->retries->retryQuarantined();
    }
    elseif ($action === 'retry' && $selected) {
      $count = $this->retries->retryQuarantined($selected);
    }
    elseif ($action === 'dismiss' && $selected) {
      $this->quarantine->setStatus($selected, 'dismissed');
      $count = count($selected);
    }
    else {
      $this->messenger()->addWarning($this->t('Select at least one record.'));
      return;
    }
    $this->audit->log('quarantine_' . $action, sprintf('%d quarantined record(s): %s.', $count, $action), ['ids' => $selected]);
    $this->messenger()->addStatus($action === 'dismiss'
      ? $this->t('Dismissed @count record(s).', ['@count' => $count])
      : $this->t('Re-queued @count record(s). They are re-validated before import; fetch errors are retried by the next synchronization.', ['@count' => $count]));
  }

}
