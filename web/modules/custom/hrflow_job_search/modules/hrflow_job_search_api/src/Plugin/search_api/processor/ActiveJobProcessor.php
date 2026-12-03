<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_search_api\Plugin\search_api\processor;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\hrflow_job_core\Enum\JobStatus;
use Drupal\node\NodeInterface;
use Drupal\search_api\Attribute\SearchApiProcessor;
use Drupal\search_api\IndexInterface;
use Drupal\search_api\Processor\ProcessorPluginBase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Keeps closed, expired, archived and unpublished jobs out of the index.
 *
 * Combined with index_directly, a job that is expired or closed by the
 * pipeline is removed from public search as soon as it is saved.
 */
#[SearchApiProcessor(
  id: 'hrflow_active_job',
  label: new TranslatableMarkup('HRFlow: active jobs only'),
  description: new TranslatableMarkup('Excludes job listings that are not published and accepting applications.'),
  stages: ['alter_items' => 0],
)]
final class ActiveJobProcessor extends ProcessorPluginBase {

  /**
   * Time service.
   */
  protected TimeInterface $time;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->time = $container->get('datetime.time');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public static function supportsIndex(IndexInterface $index): bool {
    return in_array('node', $index->getEntityTypes(), TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public function alterIndexedItems(array &$items): void {
    foreach ($items as $id => $item) {
      $node = $item->getOriginalObject()->getValue();
      if (!$node instanceof NodeInterface || $node->bundle() !== 'job_listing') {
        continue;
      }
      $status = JobStatus::tryFrom((string) $node->get('field_job_status')->value);
      $closing = $node->get('field_closing_date')->value;
      if (!$node->isPublished() || !$status?->isPublic() || ($closing && strtotime($closing . ' UTC') < $this->time->getRequestTime())) {
        unset($items[$id]);
      }
    }
  }

}
