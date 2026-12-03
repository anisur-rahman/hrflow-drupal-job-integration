<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\Entity\ConfigEntityListBuilder;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Url;
use Drupal\hrflow_job_import\Provider\JobProviderManager;
use Drupal\hrflow_job_import\Service\ProviderHealth;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists recruitment providers with health and operations.
 */
final class JobProviderConfigListBuilder extends ConfigEntityListBuilder {

  public function __construct(
    EntityTypeInterface $entity_type,
    EntityStorageInterface $storage,
    protected JobProviderManager $providerManager,
    protected ProviderHealth $health,
    protected DateFormatterInterface $dateFormatter,
  ) {
    parent::__construct($entity_type, $storage);
  }

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    return new static(
      $entity_type,
      $container->get('entity_type.manager')->getStorage($entity_type->id()),
      $container->get('plugin.manager.hrflow_job_provider'),
      $container->get('hrflow_job_import.provider_health'),
      $container->get('date.formatter'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'label' => $this->t('Provider'),
      'plugin' => $this->t('Adapter'),
      'mode' => $this->t('Mode'),
      'interval' => $this->t('Interval'),
      'status' => $this->t('Status'),
      'health' => $this->t('Health'),
      'last' => $this->t('Last successful sync'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\hrflow_job_import\Entity\JobProviderConfigInterface $entity */
    $definition = $this->providerManager->getDefinition($entity->getPluginId(), FALSE);
    $health = $this->health->get($entity->id());
    return [
      'label' => $entity->label(),
      'plugin' => $definition ? (string) $definition['label'] : $this->t('Missing plugin (@id)', ['@id' => $entity->getPluginId()]),
      'mode' => $entity->getImportMode() === 'full' ? $this->t('Full snapshot') : $this->t('Incremental'),
      'interval' => $this->t('@n min', ['@n' => $entity->getSyncInterval()]),
      'status' => $entity->status() ? $this->t('Enabled') : $this->t('Disabled'),
      'health' => $this->health->label($health['status']),
      'last' => $health['last_success'] ? $this->dateFormatter->format($health['last_success'], 'short') : $this->t('Never'),
    ] + parent::buildRow($entity);
  }

  /**
   * {@inheritdoc}
   */
  public function getDefaultOperations(EntityInterface $entity, ?CacheableMetadata $cacheability = NULL): array {
    $operations = parent::getDefaultOperations($entity, $cacheability);
    $params = ['hrflow_job_provider' => $entity->id()];
    $operations['sync'] = [
      'title' => $this->t('Synchronize now'),
      'weight' => 20,
      'url' => Url::fromRoute('hrflow_job_import.provider_sync', $params),
    ];
    $operations['test'] = [
      'title' => $this->t('Test connection'),
      'weight' => 21,
      'url' => Url::fromRoute('hrflow_job_import.provider_test', $params),
    ];
    $operations['reconcile'] = [
      'title' => $this->t('Reconcile missing jobs'),
      'weight' => 22,
      'url' => Url::fromRoute('hrflow_job_import.provider_reconcile', $params),
    ];
    return $operations;
  }

  /**
   * {@inheritdoc}
   */
  public function render(): array {
    $build = parent::render();
    $build['table']['#caption'] = $this->t('Recruitment providers. Credentials are stored outside configuration and are referenced only.');
    $build['table']['#empty'] = $this->t('No providers are configured. <a href=":url">Add a provider</a>.', [':url' => Url::fromRoute('entity.hrflow_job_provider.add_form')->toString()]);
    return $build;
  }

}
