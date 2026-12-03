<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Form;

use Drupal\Component\Utility\Html;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\hrflow_job_import\Batch\FileImportBatch;
use Drupal\hrflow_job_import\Provider\JobProviderManager;
use Drupal\hrflow_job_import\Service\AuditLogger;
use Drupal\hrflow_job_import\Service\JobNormalizer;
use Drupal\hrflow_job_import\Service\JobSyncManager;
use Drupal\hrflow_job_import\Service\JobValidator;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Upload a JSON/CSV file, preview the field mapping, dry-run or import.
 *
 * Files are stored in private:// (never web accessible), size-limited and
 * restricted to .json/.csv. Preview reads only the first records.
 */
final class UploadForm extends FormBase {

  /**
   * Entity type manager.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  public function __construct(
    private readonly JobSyncManager $syncManager,
    private readonly JobProviderManager $providerManager,
    private readonly JobNormalizer $normalizer,
    private readonly JobValidator $validator,
    private readonly FileImportBatch $batch,
    private readonly FileSystemInterface $fileSystem,
    private readonly ConfigFactoryInterface $settings,
    private readonly AuditLogger $audit,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    $instance = new static(
      $container->get('hrflow_job_import.sync_manager'),
      $container->get('plugin.manager.hrflow_job_provider'),
      $container->get('hrflow_job_import.normalizer'),
      $container->get('hrflow_job_import.validator'),
      $container->get('hrflow_job_import.batch_import'),
      $container->get('file_system'),
      $container->get('config.factory'),
      $container->get('hrflow_job_import.audit'),
    );
    $instance->entityTypeManager = $container->get('entity_type.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'hrflow_job_import_upload';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $providers = [];
    foreach ($this->entityTypeManager->getStorage('hrflow_job_provider')->loadMultiple() as $id => $provider) {
      $providers[$id] = $provider->label();
    }
    $max = (int) $this->settings->get('hrflow_job_import.settings')->get('max_upload_bytes');
    $form['#attributes']['enctype'] = 'multipart/form-data';
    $form['intro'] = ['#markup' => '<p>' . $this->t('Upload a file in a provider\'s format. Uploaded files are stored privately. Manual uploads never close jobs that are absent from the file.') . '</p>'];
    $form['provider'] = [
      '#type' => 'select',
      '#title' => $this->t('File format / provider'),
      '#options' => $providers,
      '#required' => TRUE,
      '#description' => $this->t('Records are imported under this provider identity, so re-uploading the same file never creates duplicates.'),
    ];
    $form['file'] = [
      '#type' => 'file',
      '#title' => $this->t('Job file'),
      '#description' => $this->t('JSON or CSV, up to @size MB.', ['@size' => round($max / 1048576)]),
      '#attributes' => ['accept' => '.json,.csv,application/json,text/csv'],
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['preview'] = ['#type' => 'submit', '#value' => $this->t('Preview field mapping'), '#name' => 'preview'];
    $form['actions']['dry_run'] = ['#type' => 'submit', '#value' => $this->t('Dry run'), '#name' => 'dry_run'];
    $form['actions']['import'] = ['#type' => 'submit', '#value' => $this->t('Import'), '#name' => 'import', '#button_type' => 'primary'];

    if ($preview = $form_state->get('preview')) {
      $form['preview'] = $preview;
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $all = $this->getRequest()->files->get('files', []);
    $upload = $all['file'] ?? NULL;
    if (!$upload) {
      $form_state->setErrorByName('file', $this->t('Choose a file to upload.'));
      return;
    }
    if (!$upload->isValid()) {
      $form_state->setErrorByName('file', $this->t('The upload failed.'));
      return;
    }
    $extension = strtolower($upload->getClientOriginalExtension());
    $max = (int) $this->settings->get('hrflow_job_import.settings')->get('max_upload_bytes');
    if (!in_array($extension, ['json', 'csv'], TRUE)) {
      $form_state->setErrorByName('file', $this->t('Only .json and .csv files are accepted.'));
    }
    elseif ($upload->getSize() > $max) {
      $form_state->setErrorByName('file', $this->t('The file is larger than the configured limit.'));
    }
    elseif ($extension === 'json') {
      $head = (string) file_get_contents($upload->getRealPath(), FALSE, NULL, 0, 1);
      if (!in_array(ltrim($head)[0] ?? '', ['{', '['], TRUE) && trim($head) !== '') {
        $form_state->setErrorByName('file', $this->t('The file does not look like JSON.'));
      }
    }
    $form_state->set('upload', $upload);
    $form_state->set('extension', $extension);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $upload = $form_state->get('upload');
    $providerId = (string) $form_state->getValue('provider');
    $directory = 'private://hrflow/uploads';
    $this->fileSystem->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);
    $uri = $this->fileSystem->copy($upload->getRealPath(), $directory . '/' . date('Ymd-His') . '-' . $providerId . '.' . $form_state->get('extension'), FileExists::Rename);
    $action = (string) $form_state->getTriggeringElement()['#name'];
    $this->audit->log('upload', sprintf('File uploaded for %s (%s).', $providerId, $action), ['bytes' => $upload->getSize(), 'name' => Html::escape($upload->getClientOriginalName())], $providerId);

    if ($action === 'preview') {
      $form_state->set('preview', $this->preview($providerId, $uri));
      $form_state->setRebuild();
      $this->fileSystem->delete($uri);
      return;
    }
    batch_set($this->batch->build($providerId, $uri, $action === 'dry_run'));
  }

  /**
   * Builds a mapping preview of the first five records.
   */
  private function preview(string $providerId, string $uri): array {
    $adapter = $this->providerManager->createForProvider($this->syncManager->loadProvider($providerId));
    $rows = [];
    $count = 0;
    try {
      foreach ($adapter->readFile((string) $this->fileSystem->realpath($uri)) as $raw) {
        $result = $this->normalizer->normalize($adapter, $raw);
        $job = $result['job'];
        $errors = $result['errors'] ?: $this->validator->validate($job, $adapter->getProvider()->getAllowedApplyDomains());
        $salary = $job['salary'] ? sprintf('%s %s–%s / %s (≈ USD %s–%s / year)', $job['salary']['currency'], number_format($job['salary']['min']), number_format($job['salary']['max']), $job['salary']['period'], number_format($job['salary']['annual_min_usd']), number_format($job['salary']['annual_max_usd'])) : '—';
        $location = $job['locations'] ? implode('; ', array_map(fn($l) => implode(', ', array_filter($l)), $job['locations'])) : '—';
        $rows[] = [
          $job['external_id'] ?: '—',
          $job['title'] ?: '—',
          $job['organization'] ?? '—',
          $location,
          $salary,
          implode(', ', array_filter([$job['employment_type'], $job['work_arrangement']])) ?: '—',
          ($job['posted_date'] ?? '—') . ' → ' . ($job['closing_at'] ? $job['closing_at'] . ' UTC' : '—'),
          $errors ? ['data' => ['#markup' => '<strong>' . $this->t('Invalid') . '</strong>: ' . Html::escape(implode('; ', $errors))]] : $this->t('Valid'),
        ];
        if (++$count >= 5) {
          break;
        }
      }
    }
    catch (\Exception $e) {
      return ['#markup' => '<div class="messages messages--error">' . Html::escape($e->getMessage()) . '</div>'];
    }
    return [
      '#type' => 'table',
      '#caption' => $this->t('Mapping preview (first @n records). Nothing has been saved.', ['@n' => $count]),
      '#header' => [$this->t('External ID'), $this->t('Title'), $this->t('Organization'), $this->t('Locations'), $this->t('Salary'), $this->t('Type / arrangement'), $this->t('Posted → closes'), $this->t('Validation')],
      '#rows' => $rows,
      '#empty' => $this->t('No records found at the expected location in the file.'),
      '#weight' => 100,
    ];
  }

}
