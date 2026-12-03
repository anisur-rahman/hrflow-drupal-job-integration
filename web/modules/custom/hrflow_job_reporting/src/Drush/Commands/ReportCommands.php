<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_reporting\Drush\Commands;

use Consolidation\OutputFormatters\StructuredData\RowsOfFields;
use Drupal\hrflow_job_reporting\ReportBuilder;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Report command.
 */
final class ReportCommands extends DrushCommands {

  public function __construct(private readonly ReportBuilder $builder) {
    parent::__construct();
  }

  /**
   * Factory.
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('hrflow_job_reporting.builder'));
  }

  /**
   * Synchronization report per provider.
   */
  #[CLI\Command(name: 'hrflow:jobs:report')]
  #[CLI\Option(name: 'days', description: 'Reporting window in days (default 1).')]
  #[CLI\Option(name: 'source', description: 'Limit to one provider ID.')]
  #[CLI\Usage(name: 'drush hrflow:jobs:report --days=7 --format=csv', description: 'Weekly report as CSV.')]
  #[CLI\DefaultTableFields(fields: ['id', 'health', 'active_jobs', 'runs', 'failed_runs', 'created', 'updated', 'unchanged', 'quarantined', 'avg_response_ms'])]
  public function report(array $options = ['days' => 1, 'source' => NULL, 'format' => 'table']): RowsOfFields {
    $report = $this->builder->build(time() - max(1, (int) $options['days']) * 86400, $options['source'] ?: NULL);
    $t = $report['totals'];
    $this->io()->text(sprintf('Jobs: %d total, %d active, %d expired, %d closed | open quarantine: %d | duplicates to review: %d | queue: %d (+%d retry)', $t['total'], $t['active'], $t['expired'], $t['closed'], $t['failed_records'], $t['duplicates'], $report['queue']['depth'], $report['queue']['retry']));
    return new RowsOfFields(array_map(static function ($row) {
      $row['last_success'] = $row['last_success'] ? gmdate('Y-m-d H:i', $row['last_success']) : '-';
      $row['enabled'] = $row['enabled'] ? 'yes' : 'no';
      return $row;
    }, $report['by_provider']));
  }

}
