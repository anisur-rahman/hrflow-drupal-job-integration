<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\Entity\EntityDeleteForm;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\hrflow_job_import\Form\JobProviderConfigForm;
use Drupal\hrflow_job_import\JobProviderConfigListBuilder;

/**
 * Defines the recruitment provider configuration entity.
 */
#[ConfigEntityType(
  id: 'hrflow_job_provider',
  label: new TranslatableMarkup('Job provider'),
  label_collection: new TranslatableMarkup('Job providers'),
  label_singular: new TranslatableMarkup('job provider'),
  label_plural: new TranslatableMarkup('job providers'),
  config_prefix: 'provider',
  entity_keys: [
    'id' => 'id',
    'label' => 'label',
    'status' => 'status',
    'weight' => 'weight',
  ],
  handlers: [
    'list_builder' => JobProviderConfigListBuilder::class,
    'form' => [
      'add' => JobProviderConfigForm::class,
      'edit' => JobProviderConfigForm::class,
      'delete' => EntityDeleteForm::class,
    ],
    'route_provider' => [
      'html' => AdminHtmlRouteProvider::class,
    ],
  ],
  links: [
    'collection' => '/admin/hrflow/jobs/sources',
    'add-form' => '/admin/hrflow/jobs/sources/add',
    'edit-form' => '/admin/hrflow/jobs/sources/{hrflow_job_provider}',
    'delete-form' => '/admin/hrflow/jobs/sources/{hrflow_job_provider}/delete',
    'enable' => '/admin/hrflow/jobs/sources/{hrflow_job_provider}/enable',
    'disable' => '/admin/hrflow/jobs/sources/{hrflow_job_provider}/disable',
  ],
  admin_permission: 'administer hrflow job providers',
  label_count: [
    'singular' => '@count job provider',
    'plural' => '@count job providers',
  ],
  config_export: [
    'id',
    'label',
    'plugin',
    'description',
    'base_url',
    'endpoint',
    'file_location',
    'auth',
    'timeout',
    'rate_limit',
    'pagination',
    'sync_interval',
    'import_mode',
    'timezone',
    'grace_period_hours',
    'contract_verified',
    'allowed_apply_domains',
    'field_mapping',
    'weight',
  ],
)]
final class JobProviderConfig extends ConfigEntityBase implements JobProviderConfigInterface {

  /**
   * Id.
   */
  protected string $id;
  /**
   * Label.
   */
  protected string $label;
  /**
   * Plugin.
   */
  protected string $plugin = 'usajobs';
  /**
   * Description.
   */
  protected string $description = '';
  /**
   * Base url.
   */
  protected string $base_url = '';
  /**
   * Endpoint.
   */
  protected string $endpoint = '';
  /**
   * File location.
   */
  protected string $file_location = '';

  /**
   * Authentication references.
   *
   * @var array<string, string>
   */
  protected array $auth = ['method' => 'none'];
  /**
   * Timeout.
   */
  protected int $timeout = 30;
  /**
   * Rate limit.
   */
  protected int $rate_limit = 60;

  /**
   * Pagination settings.
   *
   * @var array{page_size?: int, max_pages?: int}
   */
  protected array $pagination = ['page_size' => 0, 'max_pages' => 100];
  /**
   * Sync interval.
   */
  protected int $sync_interval = 15;
  /**
   * Import mode.
   */
  protected string $import_mode = 'full';
  /**
   * Timezone.
   */
  protected string $timezone = 'UTC';
  /**
   * Grace period hours.
   */
  protected int $grace_period_hours = 24;
  /**
   * Contract verified.
   */
  protected bool $contract_verified = FALSE;

  /**
   * Allowed application URL domains.
   *
   * @var string[]
   */
  protected array $allowed_apply_domains = [];

  /**
   * Field mapping overrides.
   *
   * @var array<string, string>
   */
  protected array $field_mapping = [];
  /**
   * Weight.
   */
  protected int $weight = 0;

  /**
   * {@inheritdoc}
   */
  public function getPluginId(): string {
    return $this->plugin;
  }

  /**
   * {@inheritdoc}
   */
  public function getBaseUrl(): string {
    return rtrim($this->base_url, '/');
  }

  /**
   * {@inheritdoc}
   */
  public function getEndpoint(): string {
    return $this->endpoint;
  }

  /**
   * {@inheritdoc}
   */
  public function getFileLocation(): string {
    return $this->file_location;
  }

  /**
   * {@inheritdoc}
   */
  public function getAuth(): array {
    return $this->auth + ['method' => 'none'];
  }

  /**
   * {@inheritdoc}
   */
  public function getTimeout(): int {
    return max(1, min(120, $this->timeout));
  }

  /**
   * {@inheritdoc}
   */
  public function getRateLimit(): int {
    return max(1, $this->rate_limit);
  }

  /**
   * {@inheritdoc}
   */
  public function getPageSize(): int {
    return (int) ($this->pagination['page_size'] ?? 0);
  }

  /**
   * {@inheritdoc}
   */
  public function getMaxPages(): int {
    return max(1, (int) ($this->pagination['max_pages'] ?? 100));
  }

  /**
   * {@inheritdoc}
   */
  public function getSyncInterval(): int {
    return max(1, $this->sync_interval);
  }

  /**
   * {@inheritdoc}
   */
  public function getImportMode(): string {
    return $this->import_mode === 'incremental' ? 'incremental' : 'full';
  }

  /**
   * {@inheritdoc}
   */
  public function getTimezone(): string {
    return in_array($this->timezone, \DateTimeZone::listIdentifiers(), TRUE) ? $this->timezone : 'UTC';
  }

  /**
   * {@inheritdoc}
   */
  public function getGracePeriodHours(): int {
    return max(0, $this->grace_period_hours);
  }

  /**
   * {@inheritdoc}
   */
  public function isContractVerified(): bool {
    return $this->contract_verified;
  }

  /**
   * {@inheritdoc}
   */
  public function getAllowedApplyDomains(): array {
    return array_values(array_filter(array_map('strtolower', $this->allowed_apply_domains)));
  }

  /**
   * {@inheritdoc}
   */
  public function getFieldMapping(): array {
    return array_filter($this->field_mapping, 'is_string');
  }

}
