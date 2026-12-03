<?php

declare(strict_types=1);

namespace Drupal\hrflow_site\Plugin\Block;

use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\hrflow_site\JobStats;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Base for HRFlow blocks that show job statistics.
 */
abstract class HrflowBlockBase extends BlockBase implements ContainerFactoryPluginInterface {

  public function __construct(array $configuration, $plugin_id, $plugin_definition, protected readonly JobStats $stats) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static($configuration, $plugin_id, $plugin_definition, $container->get('hrflow_site.stats'));
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags(): array {
    return Cache::mergeTags(parent::getCacheTags(), ['node_list:job_listing', 'hrflow_job_stats']);
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheMaxAge(): int {
    return 900;
  }

  /**
   * URL-friendly slug used by the contextual Views pages.
   */
  protected static function slug(string $name): string {
    return trim(strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $name) ?? ''), '-');
  }

}
