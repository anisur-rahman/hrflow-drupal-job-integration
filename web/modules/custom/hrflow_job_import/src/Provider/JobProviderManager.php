<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Provider;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\DefaultPluginManager;
use Drupal\hrflow_job_import\Attribute\JobProvider;
use Drupal\hrflow_job_import\Entity\JobProviderConfigInterface;

/**
 * Discovers provider adapters in any module's Plugin/JobProvider directory.
 */
final class JobProviderManager extends DefaultPluginManager {

  public function __construct(\Traversable $namespaces, CacheBackendInterface $cache_backend, ModuleHandlerInterface $module_handler) {
    parent::__construct('Plugin/JobProvider', $namespaces, $module_handler, JobProviderInterface::class, JobProvider::class);
    $this->alterInfo('hrflow_job_provider_info');
    $this->setCacheBackend($cache_backend, 'hrflow_job_provider_plugins');
  }

  /**
   * Creates an adapter bound to a provider configuration.
   */
  public function createForProvider(JobProviderConfigInterface $provider): JobProviderInterface {
    /** @var \Drupal\hrflow_job_import\Provider\JobProviderInterface $instance */
    $instance = $this->createInstance($provider->getPluginId());
    return $instance->setProvider($provider);
  }

  /**
   * Options list for forms.
   *
   * @return array<string, string>
   *   Plugin labels keyed by ID.
   */
  public function getOptions(): array {
    $options = [];
    foreach ($this->getDefinitions() as $id => $definition) {
      $options[$id] = (string) $definition['label'];
    }
    asort($options);
    return $options;
  }

}
