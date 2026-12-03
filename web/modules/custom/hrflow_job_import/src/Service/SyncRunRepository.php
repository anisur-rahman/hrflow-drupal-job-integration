<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\Core\Database\Statement\FetchAs;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Session\AccountProxyInterface;

/**
 * Data access for synchronization runs.
 */
final class SyncRunRepository {

  public const TABLE = 'hrflow_job_sync_run';

  public const COUNTERS = ['pages', 'fetched', 'queued', 'processed', 'created', 'updated', 'unchanged', 'failed', 'quarantined', 'duplicates', 'closed', 'expired', 'retried'];

  public function __construct(
    private readonly Connection $database,
    private readonly TimeInterface $time,
    private readonly AccountProxyInterface $currentUser,
  ) {}

  /**
   * Creates a run and returns its ID.
   */
  public function create(string $providerId, string $trigger, string $mode, bool $dryRun): int {
    return (int) $this->database->insert(self::TABLE)->fields([
      'provider_id' => $providerId,
      'trigger_type' => $trigger,
      'mode' => $mode,
      'dry_run' => (int) $dryRun,
      'status' => 'running',
      'uid' => (int) $this->currentUser->id(),
      'started' => $this->time->getCurrentTime(),
    ])->execute();
  }

  /**
   * Loads a run.
   */
  public function load(int $runId): ?array {
    $row = $this->database->select(self::TABLE, 'r')->fields('r')->condition('run_id', $runId)->execute()->fetchAssoc();
    return $row ?: NULL;
  }

  /**
   * Updates arbitrary columns.
   */
  public function update(int $runId, array $values): void {
    $this->database->update(self::TABLE)->fields($values)->condition('run_id', $runId)->execute();
  }

  /**
   * Atomically increments counters (safe with concurrent workers).
   *
   * @param int $runId
   *   Run ID.
   * @param array<string, int> $increments
   *   Counter => amount.
   */
  public function increment(int $runId, array $increments): void {
    $increments = array_filter($increments, static fn($amount, $counter) => $amount && in_array($counter, self::COUNTERS, TRUE), ARRAY_FILTER_USE_BOTH);
    if (!$runId || !$increments) {
      return;
    }
    $query = $this->database->update(self::TABLE)->condition('run_id', $runId);
    foreach ($increments as $counter => $amount) {
      $query->expression($counter, "[$counter] + :inc_$counter", [":inc_$counter" => (int) $amount]);
    }
    $query->execute();
  }

  /**
   * Moves a run from one status to another only if it is still in $from.
   *
   * @return bool
   *   TRUE when this caller won the transition.
   */
  public function transition(int $runId, string $from, string $to): bool {
    return (bool) $this->database->update(self::TABLE)
      ->fields(['status' => $to])
      ->condition('run_id', $runId)
      ->condition('status', $from)
      ->execute();
  }

  /**
   * Runs waiting for queue processing to finish.
   *
   * @return int[]
   *   Run IDs.
   */
  public function pendingRunIds(): array {
    return array_map('intval', $this->database->select(self::TABLE, 'r')
      ->fields('r', ['run_id'])
      ->condition('status', 'queued')
      ->execute()->fetchCol());
  }

  /**
   * Last run of a provider with any of the given statuses.
   */
  public function lastRun(string $providerId, array $statuses = []): ?array {
    $query = $this->database->select(self::TABLE, 'r')->fields('r')
      ->condition('provider_id', $providerId)
      ->condition('dry_run', 0)
      ->orderBy('run_id', 'DESC')
      ->range(0, 1);
    if ($statuses) {
      $query->condition('status', $statuses, 'IN');
    }
    $row = $query->execute()->fetchAssoc();
    return $row ?: NULL;
  }

  /**
   * Paged history for the admin UI.
   *
   * @return array[]
   *   Rows.
   */
  public function history(?string $providerId, int $limit, int $offset = 0, ?int $since = NULL): array {
    $query = $this->database->select(self::TABLE, 'r')->fields('r')->orderBy('run_id', 'DESC')->range($offset, $limit);
    if ($providerId) {
      $query->condition('provider_id', $providerId);
    }
    if ($since) {
      $query->condition('started', $since, '>=');
    }
    return $query->execute()->fetchAll(FetchAs::Associative);
  }

  /**
   * Counts runs for paging.
   */
  public function count(?string $providerId = NULL, ?int $since = NULL): int {
    $query = $this->database->select(self::TABLE, 'r');
    if ($providerId) {
      $query->condition('provider_id', $providerId);
    }
    if ($since) {
      $query->condition('started', $since, '>=');
    }
    return (int) $query->countQuery()->execute()->fetchField();
  }

}
