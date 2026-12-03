<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\Core\Database\Statement\FetchAs;
use Drupal\Core\Database\Connection;

/**
 * Data access for the hrflow_job_identity table.
 */
final class IdentityRepository {

  public const TABLE = 'hrflow_job_identity';

  public function __construct(private readonly Connection $database) {}

  /**
   * Finds the identity row for a provider feed and external ID.
   */
  public function find(string $providerId, string $externalId): ?array {
    $row = $this->database->select(self::TABLE, 'i')
      ->fields('i')
      ->condition('provider_id', $providerId)
      ->condition('external_id', $externalId)
      ->execute()
      ->fetchAssoc();
    return $row ?: NULL;
  }

  /**
   * Finds identity rows by node ID.
   */
  public function findByNode(int $nid): ?array {
    $row = $this->database->select(self::TABLE, 'i')->fields('i')->condition('nid', $nid)->range(0, 1)->execute()->fetchAssoc();
    return $row ?: NULL;
  }

  /**
   * Inserts a row. Throws IntegrityConstraintViolationException on a race.
   */
  public function insert(array $values): int {
    return (int) $this->database->insert(self::TABLE)->fields($values)->execute();
  }

  /**
   * Updates a row by ID.
   */
  public function update(int $id, array $values): void {
    $this->database->update(self::TABLE)->fields($values)->condition('id', $id)->execute();
  }

  /**
   * Candidate rows sharing an apply URL or organization+requisition key.
   *
   * @return array[]
   *   Rows from other identities.
   */
  public function findCandidates(?string $applyUrlHash, ?string $orgRequisitionKey, int $excludeId = 0): array {
    if (!$applyUrlHash && !$orgRequisitionKey) {
      return [];
    }
    $query = $this->database->select(self::TABLE, 'i')->fields('i')->condition('id', $excludeId, '<>')->isNotNull('nid');
    $or = $query->orConditionGroup();
    if ($applyUrlHash) {
      $or->condition('apply_url_hash', $applyUrlHash);
    }
    if ($orgRequisitionKey) {
      $or->condition('org_requisition_key', $orgRequisitionKey);
    }
    return $query->condition($or)->range(0, 20)->execute()->fetchAll(FetchAs::Associative);
  }

  /**
   * Active identities of a provider not seen in the given run.
   *
   * @return array[]
   *   Rows.
   */
  public function findMissing(string $providerId, int $runId): array {
    return $this->database->select(self::TABLE, 'i')
      ->fields('i')
      ->condition('provider_id', $providerId)
      ->condition('last_run_id', $runId, '<>')
      ->condition('status', ['active'], 'IN')
      ->execute()
      ->fetchAll(FetchAs::Associative);
  }

  /**
   * Counts active identities for a provider.
   */
  public function countActive(string $providerId): int {
    return (int) $this->database->select(self::TABLE, 'i')
      ->condition('provider_id', $providerId)
      ->condition('status', 'active')
      ->countQuery()->execute()->fetchField();
  }

}
