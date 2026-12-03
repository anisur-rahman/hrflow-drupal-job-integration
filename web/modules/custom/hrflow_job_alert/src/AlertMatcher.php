<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_alert;

use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Finds active jobs matching an alert that appeared after a timestamp.
 */
final class AlertMatcher {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Connection $database,
  ) {}

  /**
   * Matching node IDs (newest first).
   *
   * @return int[]
   *   Node IDs.
   */
  public function match(array $criteria, int $since, int $limit = 25): array {
    $query = $this->entityTypeManager->getStorage('node')->getQuery()->accessCheck(TRUE)
      ->condition('type', 'job_listing')
      ->condition('status', 1)
      ->condition('field_job_status', ['published', 'updated'], 'IN')
      ->condition('created', $since, '>')
      ->sort('created', 'DESC')
      ->range(0, $limit);
    if (!empty($criteria['keywords'])) {
      $or = $query->orConditionGroup()
        ->condition('title', $criteria['keywords'], 'CONTAINS')
        ->condition('body.value', $criteria['keywords'], 'CONTAINS')
        ->condition('field_skills.entity.name', $criteria['keywords'], 'CONTAINS');
      $query->condition($or);
    }
    foreach (['category' => 'field_job_category', 'state' => 'field_state', 'work_arrangement' => 'field_work_arrangement'] as $key => $field) {
      if (!empty($criteria[$key]) && ctype_digit((string) $criteria[$key])) {
        $query->condition($field, (int) $criteria[$key]);
      }
    }
    if (!empty($criteria['salary_min']) && is_numeric($criteria['salary_min'])) {
      $query->condition('field_salary_annual_max', (float) $criteria['salary_min'], '>=');
    }
    return array_map('intval', array_values($query->execute()));
  }

}
