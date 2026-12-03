<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\Core\Database\Statement\FetchAs;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Queue\QueueFactory;

/**
 * Exponential-backoff retries, dead-lettering and manual retries.
 *
 * Temporary failures are parked in hrflow_job_retry with an available_at
 * time (base * 2^(attempt-1), capped, plus jitter). Cron releases due items
 * back into the queue. After max_retries the item is dead-lettered into the
 * quarantine table, from where an operator can retry it manually.
 */
final class JobRetryManager {

  public const QUEUE = 'hrflow_job_import';

  public function __construct(
    private readonly Connection $database,
    private readonly QueueFactory $queueFactory,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly QuarantineRepository $quarantine,
    private readonly SyncRunRepository $runs,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Schedules a retry or dead-letters the item.
   *
   * @return bool
   *   TRUE when a retry was scheduled, FALSE when dead-lettered.
   */
  public function scheduleRetry(array $item, string $error): bool {
    $settings = $this->configFactory->get('hrflow_job_import.settings');
    $attempt = (int) ($item['attempt'] ?? 0) + 1;
    $item['attempt'] = $attempt;
    if ($attempt > (int) $settings->get('max_retries')) {
      $this->quarantine->add((int) $item['run_id'], (string) $item['provider_id'], (string) ($item['job']['external_id'] ?? ''), 'dead_letter', [$error], $item['job'] ?? [], $attempt - 1);
      return FALSE;
    }
    $this->database->insert('hrflow_job_retry')->fields([
      'run_id' => (int) $item['run_id'],
      'provider_id' => (string) $item['provider_id'],
      'external_id' => mb_substr((string) ($item['job']['external_id'] ?? ''), 0, 191),
      'data' => serialize($item),
      'attempts' => $attempt,
      'available_at' => $this->time->getCurrentTime() + $this->delay($attempt),
      'last_error' => mb_substr(Redactor::redact($error), 0, 2000),
      'created' => $this->time->getCurrentTime(),
    ])->execute();
    $this->runs->increment((int) $item['run_id'], ['retried' => 1]);
    return TRUE;
  }

  /**
   * Backoff delay in seconds for an attempt.
   */
  public function delay(int $attempt, ?int $retryAfter = NULL): int {
    $settings = $this->configFactory->get('hrflow_job_import.settings');
    $base = max(1, (int) $settings->get('backoff_base_seconds'));
    $max = max($base, (int) $settings->get('backoff_max_seconds'));
    $delay = min($max, $base * (2 ** max(0, $attempt - 1)));
    // Up to 10% jitter avoids synchronized retry storms across workers.
    $delay += random_int(0, (int) max(1, $delay / 10));
    return max($delay, (int) $retryAfter);
  }

  /**
   * Moves due retries back into the queue.
   *
   * @return int
   *   Items released.
   */
  public function releaseDue(int $limit = 500): int {
    $rows = $this->database->select('hrflow_job_retry', 'r')
      ->fields('r', ['id', 'data'])
      ->condition('available_at', $this->time->getCurrentTime(), '<=')
      ->orderBy('available_at')
      ->range(0, $limit)
      ->execute()->fetchAll();
    $queue = $this->queueFactory->get(self::QUEUE, TRUE);
    $released = 0;
    foreach ($rows as $row) {
      $deleted = $this->database->delete('hrflow_job_retry')->condition('id', $row->id)->execute();
      // Only the process that deleted the row re-queues it (safe with concurrent cron).
      if ($deleted) {
        $queue->createItem(unserialize($row->data, ['allowed_classes' => FALSE]));
        $released++;
      }
    }
    return $released;
  }

  /**
   * Re-queues quarantined dead letters / invalid records for another attempt.
   *
   * Invalid records are re-validated by the worker, so a record only
   * succeeds if the data or configuration has been fixed.
   *
   * @param int[] $ids
   *   Quarantine IDs; empty for all open dead letters.
   *
   * @return int
   *   Items re-queued.
   */
  public function retryQuarantined(array $ids = []): int {
    $query = $this->database->select(QuarantineRepository::TABLE, 'q')->fields('q')->condition('status', 'open');
    if ($ids) {
      $query->condition('id', $ids, 'IN');
    }
    else {
      $query->condition('type', 'dead_letter');
    }
    $queue = $this->queueFactory->get(self::QUEUE, TRUE);
    $count = 0;
    $retried = [];
    foreach ($query->execute()->fetchAll(FetchAs::Associative) as $row) {
      $payload = json_decode((string) $row['payload'], TRUE);
      if (!is_array($payload) || $row['type'] === 'fetch_error') {
        continue;
      }
      $queue->createItem([
        'run_id' => (int) $row['run_id'],
        'provider_id' => $row['provider_id'],
        'job' => $payload,
        'attempt' => 0,
        'revalidate' => TRUE,
        'manual_retry' => (int) $row['id'],
      ]);
      $retried[] = (int) $row['id'];
      $count++;
    }
    $this->quarantine->setStatus($retried, 'retried');
    return $count;
  }

  /**
   * Number of items waiting for a retry.
   */
  public function pendingCount(): int {
    return (int) $this->database->select('hrflow_job_retry')->countQuery()->execute()->fetchField();
  }

}
