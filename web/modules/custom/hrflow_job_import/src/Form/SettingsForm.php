<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Form;

use Drupal\Core\Site\Settings;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Global integration settings.
 */
final class SettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'hrflow_job_import_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['hrflow_job_import.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('hrflow_job_import.settings');
    $number = fn(string $key, $title, int $min, int $max, $description = NULL) => [
      '#type' => 'number',
      '#title' => $title,
      '#min' => $min,
      '#max' => $max,
      '#default_value' => $config->get($key),
      '#description' => $description,
      '#config_target' => 'hrflow_job_import.settings:' . $key,
    ];
    $form['processing'] = ['#type' => 'details', '#title' => $this->t('Processing'), '#open' => TRUE];
    $form['processing']['batch_size'] = $number('batch_size', $this->t('Batch size'), 1, 1000, $this->t('Records per Batch API step for uploads.'));
    $form['processing']['max_retries'] = $number('max_retries', $this->t('Maximum retries'), 0, 20, $this->t('Temporary failures are retried this many times before dead-lettering.'));
    $form['processing']['backoff_base_seconds'] = $number('backoff_base_seconds', $this->t('Backoff base (seconds)'), 1, 3600);
    $form['processing']['backoff_max_seconds'] = $number('backoff_max_seconds', $this->t('Maximum backoff (seconds)'), 1, 86400);
    $form['processing']['max_records_per_run'] = $number('max_records_per_run', $this->t('Maximum records per run'), 1, 2000000);

    $form['http'] = ['#type' => 'details', '#title' => $this->t('HTTP and security limits'), '#open' => TRUE];
    $form['http']['max_payload_bytes'] = $number('max_payload_bytes', $this->t('Maximum response size (bytes)'), 1024, 536870912);
    $form['http']['max_upload_bytes'] = $number('max_upload_bytes', $this->t('Maximum upload size (bytes)'), 1024, 536870912);
    $form['http']['http_max_attempts'] = $number('http_max_attempts', $this->t('HTTP attempts per request'), 1, 10);
    $form['http']['max_retry_after_seconds'] = $number('max_retry_after_seconds', $this->t('Longest Retry-After waited inline (seconds)'), 0, 600, $this->t('Longer waits are rescheduled by cron instead of blocking a worker.'));
    $form['http']['allowlist'] = [
      '#type' => 'item',
      '#title' => $this->t('Approved provider hosts'),
      '#markup' => '<code>' . htmlspecialchars(implode(', ', Settings::get('hrflow_allowed_provider_hosts', []))) . '</code>',
      '#description' => $this->t('Controlled by operations through HRFLOW_ALLOWED_PROVIDER_HOSTS; it cannot be widened from this form.'),
    ];

    $form['reconciliation'] = ['#type' => 'details', '#title' => $this->t('Reconciliation safety'), '#open' => TRUE];
    $form['reconciliation']['reconciliation_max_missing_ratio'] = [
      '#type' => 'number',
      '#title' => $this->t('Abort when more than this share of active jobs is missing'),
      '#step' => 0.05,
      '#min' => 0,
      '#max' => 1,
      '#config_target' => 'hrflow_job_import.settings:reconciliation_max_missing_ratio',
    ];
    $form['reconciliation']['invalid_ratio_abort_threshold'] = [
      '#type' => 'number',
      '#title' => $this->t('Do not trust snapshots with more than this share of invalid records'),
      '#step' => 0.05,
      '#min' => 0,
      '#max' => 1,
      '#config_target' => 'hrflow_job_import.settings:invalid_ratio_abort_threshold',
    ];
    $form['reconciliation']['reconciliation_min_records'] = $number('reconciliation_min_records', $this->t('Minimum records in a snapshot'), 1, 100000);

    $form['schedules'] = ['#type' => 'details', '#title' => $this->t('Schedules (seconds)'), '#open' => FALSE];
    foreach (['fetch' => $this->t('Retrieve jobs'), 'queue' => $this->t('Queue retries/finalization'), 'expire' => $this->t('Expiration checks'), 'reconcile' => $this->t('Full reconciliation'), 'report' => $this->t('Synchronization report'), 'cleanup' => $this->t('Log cleanup')] as $key => $label) {
      $form['schedules'][$key] = [
        '#type' => 'number',
        '#title' => $label,
        '#min' => 60,
        '#max' => 2592000,
        '#config_target' => "hrflow_job_import.settings:schedules.$key",
      ];
    }
    $form['retention'] = ['#type' => 'details', '#title' => $this->t('Retention (days)'), '#open' => FALSE];
    foreach (['sync_runs_days' => $this->t('Synchronization runs'), 'audit_days' => $this->t('Audit log'), 'quarantine_days' => $this->t('Resolved quarantine entries')] as $key => $label) {
      $form['retention'][$key] = ['#type' => 'number', '#title' => $label, '#min' => 1, '#max' => 3650, '#config_target' => "hrflow_job_import.settings:retention.$key"];
    }
    $form['notifications'] = ['#type' => 'details', '#title' => $this->t('Notifications'), '#open' => TRUE];
    $form['notifications']['notify_on_failure'] = ['#type' => 'checkbox', '#title' => $this->t('Email administrators when a synchronization fails'), '#config_target' => 'hrflow_job_import.settings:notify_on_failure'];
    $form['notifications']['notify_email'] = ['#type' => 'email', '#title' => $this->t('Notification address'), '#description' => $this->t('Defaults to the site email address.'), '#config_target' => 'hrflow_job_import.settings:notify_email'];
    return parent::buildForm($form, $form_state);
  }

}
