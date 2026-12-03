<?php

declare(strict_types=1);

namespace Drupal\hrflow_site;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\hrflow_job_core\Enum\JobStatus;

/**
 * Aggregate counts of active jobs for public blocks.
 */
final class JobStats {

  public function __construct(
    private readonly Connection $database,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Base query over active (public, not past closing) jobs.
   */
  public function activeQuery(): SelectInterface {
    $query = $this->database->select('node_field_data', 'n');
    $query->innerJoin('node__field_job_status', 's', 's.entity_id = n.nid');
    $query->leftJoin('node__field_closing_date', 'c', 'c.entity_id = n.nid');
    $query->condition('n.type', 'job_listing')->condition('n.status', 1)
      ->condition('s.field_job_status_value', JobStatus::publicValues(), 'IN');
    $open = $query->orConditionGroup()->isNull('c.field_closing_date_value')
      ->condition('c.field_closing_date_value', gmdate('Y-m-d\TH:i:s', $this->time->getRequestTime()), '>=');
    return $query->condition($open);
  }

  /**
   * Number of active jobs.
   */
  public function activeJobs(): int {
    return (int) $this->activeQuery()->countQuery()->execute()->fetchField();
  }

  /**
   * Distinct values of a reference field among active jobs.
   */
  public function distinct(string $field): int {
    $query = $this->activeQuery();
    $query->innerJoin("node__$field", 'f', 'f.entity_id = n.nid');
    $query->addExpression("COUNT(DISTINCT f.{$field}_target_id)", 'c');
    return (int) $query->execute()->fetchField();
  }

  /**
   * Active job counts keyed by canonical key for a taxonomy field.
   *
   * @return array<string, int>
   *   Counts.
   */
  public function countsByKey(string $field): array {
    $query = $this->activeQuery();
    $query->innerJoin("node__$field", 'f', 'f.entity_id = n.nid');
    $query->innerJoin('taxonomy_term__field_canonical_key', 'k', "k.entity_id = f.{$field}_target_id");
    $query->addField('k', 'field_canonical_key_value', 'k');
    $query->addExpression('COUNT(DISTINCT n.nid)', 'c');
    $query->groupBy('k.field_canonical_key_value');
    return array_map('intval', $query->execute()->fetchAllKeyed());
  }

  /**
   * Location select options (states with active jobs).
   *
   * @return array<int, array{value: string, label: string}>
   *   Options.
   */
  public function stateOptions(): array {
    $query = $this->activeQuery();
    $query->innerJoin('node__field_state', 'f', 'f.entity_id = n.nid');
    $query->innerJoin('taxonomy_term_field_data', 't', 't.tid = f.field_state_target_id');
    $query->addField('t', 'tid');
    $query->addField('t', 'name');
    $query->addExpression('COUNT(DISTINCT n.nid)', 'c');
    $query->groupBy('t.tid')->groupBy('t.name')->orderBy('t.name');
    return array_map(static fn($r) => ['value' => (string) $r->tid, 'label' => sprintf('%s (%d)', $r->name, $r->c)], $query->execute()->fetchAll());
  }

  /**
   * Top terms of a field.
   *
   * @return array<int, array{name: string, count: int}>
   *   Rows.
   */
  public function topTerms(string $field, int $limit): array {
    $query = $this->activeQuery();
    $query->innerJoin("node__$field", 'f', 'f.entity_id = n.nid');
    $query->innerJoin('taxonomy_term_field_data', 't', "t.tid = f.{$field}_target_id");
    $query->addField('t', 'name');
    $query->addExpression('COUNT(DISTINCT n.nid)', 'c');
    $query->groupBy('t.name')->orderBy('c', 'DESC')->orderBy('t.name')->range(0, $limit);
    return array_map(static fn($r) => ['name' => (string) $r->name, 'count' => (int) $r->c], $query->execute()->fetchAll());
  }

}
