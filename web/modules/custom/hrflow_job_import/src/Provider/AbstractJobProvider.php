<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Provider;

use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Plugin\PluginBase;
use Drupal\hrflow_job_import\Entity\JobProviderConfigInterface;
use Drupal\hrflow_job_import\Service\CredentialResolver;
use Drupal\hrflow_job_import\Service\JobApiClient;
use Drupal\hrflow_job_import\Service\JsonFileReader;
use Drupal\hrflow_job_import\Service\UrlPolicy;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shared adapter plumbing.
 *
 * Injected services, field-mapping overrides and path helpers.
 */
abstract class AbstractJobProvider extends PluginBase implements JobProviderInterface, ContainerFactoryPluginInterface {

  /**
   * Provider.
   */
  protected ?JobProviderConfigInterface $provider = NULL;

  /**
   * JSON pointer to the record list inside a file of this format.
   */
  protected string $filePointer = '';

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected readonly JobApiClient $apiClient,
    protected readonly JsonFileReader $fileReader,
    protected readonly CredentialResolver $credentials,
    protected readonly UrlPolicy $urlPolicy,
    protected readonly FileSystemInterface $fileSystem,
    protected readonly LoggerInterface $logger,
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
      $container->get('hrflow_job_import.api_client'),
      $container->get('hrflow_job_import.json_file_reader'),
      $container->get('hrflow_job_import.credentials'),
      $container->get('hrflow_job_import.url_policy'),
      $container->get('file_system'),
      $container->get('logger.channel.hrflow_job_import'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function setProvider(JobProviderConfigInterface $provider): static {
    $this->provider = $provider;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getProvider(): JobProviderConfigInterface {
    if (!$this->provider) {
      throw new \LogicException('Adapter is not bound to a provider configuration.');
    }
    return $this->provider;
  }

  /**
   * {@inheritdoc}
   */
  public function supportsIncremental(): bool {
    return (bool) ($this->pluginDefinition['supports_incremental'] ?? FALSE);
  }

  /**
   * {@inheritdoc}
   */
  public function readFile(string $path): \Generator {
    yield from $this->fileReader->iterate($path, $this->filePointer);
  }

  /**
   * Reads a value by dot path, honouring per-provider field mapping overrides.
   *
   * @param array $record
   *   Raw record.
   * @param string $canonical
   *   Canonical field name (key in the provider's field_mapping).
   * @param string $defaultPath
   *   Default dot path in the record ("salary.minimum").
   */
  protected function value(array $record, string $canonical, string $defaultPath): mixed {
    $path = $this->provider?->getFieldMapping()[$canonical] ?? $defaultPath;
    return static::path($record, $path);
  }

  /**
   * Dot-path getter ("a.b.0.c").
   */
  public static function path(array $data, string $path): mixed {
    $current = $data;
    foreach (explode('.', $path) as $segment) {
      if (is_array($current) && array_key_exists($segment, $current)) {
        $current = $current[$segment];
      }
      else {
        return NULL;
      }
    }
    return $current;
  }

  /**
   * Absolute URL for the configured endpoint.
   */
  protected function endpointUrl(): string {
    $endpoint = $this->getProvider()->getEndpoint();
    return preg_match('#^https?://#', $endpoint) ? $endpoint : $this->getProvider()->getBaseUrl() . '/' . ltrim($endpoint, '/');
  }

  /**
   * Creates a private temporary file for downloads.
   */
  protected function tempFile(string $extension): string {
    $directory = 'private://hrflow/tmp';
    $this->fileSystem->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY);
    return $this->fileSystem->realpath($directory) . '/' . $this->getProvider()->id() . '-' . bin2hex(random_bytes(6)) . '.' . $extension;
  }

  /**
   * Maps truthy provider values.
   */
  protected static function bool(mixed $value): bool {
    return in_array(is_string($value) ? strtolower($value) : $value, [TRUE, 1, '1', 'true', 'yes', 'y'], TRUE);
  }

}
