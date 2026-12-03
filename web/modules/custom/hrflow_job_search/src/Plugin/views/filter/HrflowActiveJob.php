<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_search\Plugin\views\filter;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\hrflow_job_core\Enum\JobStatus;
use Drupal\views\Attribute\ViewsFilter;
use Drupal\views\Plugin\views\filter\FilterPluginBase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Restricts results to active jobs.
 *
 * Active means a public lifecycle status (published/updated) and a closing
 * time that is empty or in the future. The closing-date check runs at query
 * time, so a job disappears from listings the moment it closes even before
 * the hourly expiration job unpublishes it; result caches are therefore
 * limited to 15 minutes.
 */
#[ViewsFilter('hrflow_active_job')]
final class HrflowActiveJob extends FilterPluginBase {

  // Property name is defined by the Views base class.
  // phpcs:disable Drupal.NamingConventions.ValidVariableName.LowerCamelName
  /**
   * {@inheritdoc}
   */
  public $no_operator = TRUE;
  // phpcs:enable

  /**
   * Database.
   */
  protected Connection $database;
  /**
   * Time.
   */
  protected TimeInterface $time;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = new static($configuration, $plugin_id, $plugin_definition);
    $instance->database = $container->get('database');
    $instance->time = $container->get('datetime.time');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function canExpose(): bool {
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function query(): void {
    $this->ensureMyTable();
    $status = $this->database->select('node__field_job_status', 's')->fields('s', ['entity_id'])
      ->condition('s.field_job_status_value', JobStatus::publicValues(), 'IN');
    $closed = $this->database->select('node__field_closing_date', 'c')->fields('c', ['entity_id'])
      ->condition('c.field_closing_date_value', gmdate('Y-m-d\TH:i:s', $this->time->getRequestTime()), '<');
    $this->query->addWhere($this->options['group'], "$this->tableAlias.nid", $status, 'IN');
    $this->query->addWhere($this->options['group'], "$this->tableAlias.nid", $closed, 'NOT IN');
  }

  /**
   * {@inheritdoc}
   */
  public function adminSummary(): string {
    return (string) $this->t('open and not past closing date');
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheMaxAge(): int {
    return 900;
  }

}
