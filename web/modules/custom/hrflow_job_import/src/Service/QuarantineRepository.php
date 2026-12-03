<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\Core\Database\Statement\FetchAs;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;

/**
 * Stores invalid records, fetch failures and dead letters.
 */
final class QuarantineRepository {

  public const TABLE = 'hrflow_job_quarantine';

  public function __construct(
    private readonly Connection $database,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Adds an entry. Payloads are redacted and size-limited.
   *
   * @param int $runId
   *   Synchronization run ID.
   * @param string $providerId
   *   Provider ID.
   * @param string $externalId
   *   External job ID, if known.
   * @param string $type
   *   One of invalid, dead_letter or fetch_error.
   * @param string[] $reasons
   *   Reasons.
   * @param mixed $payload
   *   Record or context to keep for review (redacted before storage).
   * @param int $attempts
   *   Attempts made so far.
   */
  public function add(int $runId, string $providerId, string $externalId, string $type, array $reasons, mixed $payload, int $attempts = 0): int {
    $now = $this->time->getCurrentTime();
    return (int) $this->database->insert(self::TABLE)->fields([
      'run_id' => $runId,
      'provider_id' => $providerId,
      'external_id' => mb_substr($externalId, 0, 191),
      'type' => $type,
      'reason' => mb_substr(Redactor::redact(implode("\n", $reasons)), 0, 10000),
      'payload' => Redactor::toJson($payload),
      'attempts' => $attempts,
      'status' => 'open',
      'created' => $now,
      'changed' => $now,
    ])->execute();
  }

  /**
   * Loads an entry.
   */
  public function load(int $id): ?array {
    $row = $this->database->select(self::TABLE, 'q')->fields('q')->condition('id', $id)->execute()->fetchAssoc();
    return $row ?: NULL;
  }

  /**
   * Sets the status of entries.
   *
   * @param int[] $ids
   *   Entry IDs.
   * @param string $status
   *   New status.
   */
  public function setStatus(array $ids, string $status): void {
    if ($ids) {
      $this->database->update(self::TABLE)
        ->fields(['status' => $status, 'changed' => $this->time->getCurrentTime()])
        ->expression('attempts', '[attempts] + :one', [':one' => $status === 'retried' ? 1 : 0])
        ->condition('id', $ids, 'IN')
        ->execute();
    }
  }

  /**
   * Lists entries for the admin UI.
   *
   * @return array[]
   *   Rows.
   */
  public function list(array $filters, int $limit, int $offset = 0): array {
    $query = $this->database->select(self::TABLE, 'q')->fields('q')->orderBy('id', 'DESC')->range($offset, $limit);
    $this->applyFilters($query, $filters);
    return $query->execute()->fetchAll(FetchAs::Associative);
  }

  /**
   * Counts entries.
   */
  public function count(array $filters = []): int {
    $query = $this->database->select(self::TABLE, 'q');
    $this->applyFilters($query, $filters);
    return (int) $query->countQuery()->execute()->fetchField();
  }

  /**
   * Applies filters (status, type, provider_id, since).
   */
  private function applyFilters($query, array $filters): void {
    foreach (['status', 'type', 'provider_id'] as $key) {
      if (!empty($filters[$key])) {
        $query->condition($key, $filters[$key]);
      }
    }
    if (!empty($filters['since'])) {
      $query->condition('created', (int) $filters['since'], '>=');
    }
  }

}
