<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_alert;

use Drupal\Core\Database\Statement\FetchAs;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Utility\Crypt;
use Drupal\Core\Database\Connection;

/**
 * Persistence for job alert subscriptions.
 */
final class AlertRepository {

  public const FREQUENCIES = ['daily' => 86400, 'weekly' => 604800];

  public function __construct(
    private readonly Connection $database,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Creates an alert.
   */
  public function create(int $uid, string $label, array $criteria, string $frequency): int {
    return (int) $this->database->insert('hrflow_job_alert')->fields([
      'uid' => $uid,
      'label' => mb_substr($label, 0, 128),
      'criteria' => json_encode(self::cleanCriteria($criteria), JSON_THROW_ON_ERROR),
      'frequency' => isset(self::FREQUENCIES[$frequency]) ? $frequency : 'daily',
      'status' => 'active',
      'token' => Crypt::randomBytesBase64(32),
      // New alerts only report jobs posted after they were created.
      'last_sent' => $this->time->getCurrentTime(),
      'created' => $this->time->getCurrentTime(),
    ])->execute();
  }

  /**
   * Loads an alert.
   */
  public function load(int $id): ?array {
    $row = $this->database->select('hrflow_job_alert', 'a')->fields('a')->condition('id', $id)->execute()->fetchAssoc();
    if (!$row) {
      return NULL;
    }
    $row['criteria'] = json_decode($row['criteria'], TRUE) ?: [];
    return $row;
  }

  /**
   * Alerts of a user.
   *
   * @return array[]
   *   Rows.
   */
  public function forUser(int $uid): array {
    $rows = $this->database->select('hrflow_job_alert', 'a')->fields('a')->condition('uid', $uid)->orderBy('id')->execute()->fetchAll(FetchAs::Associative);
    return array_map(static fn($r) => ['criteria' => json_decode($r['criteria'], TRUE) ?: []] + $r, $rows);
  }

  /**
   * Active alerts due for sending.
   *
   * @return array[]
   *   Rows.
   */
  public function due(): array {
    $now = $this->time->getCurrentTime();
    $out = [];
    foreach (self::FREQUENCIES as $frequency => $interval) {
      $rows = $this->database->select('hrflow_job_alert', 'a')->fields('a')
        ->condition('status', 'active')->condition('frequency', $frequency)
        ->condition('last_sent', $now - $interval + 300, '<=')
        ->execute()->fetchAll(FetchAs::Associative);
      foreach ($rows as $row) {
        $row['criteria'] = json_decode($row['criteria'], TRUE) ?: [];
        $out[] = $row;
      }
    }
    return $out;
  }

  /**
   * Updates columns.
   */
  public function update(int $id, array $values): void {
    $this->database->update('hrflow_job_alert')->fields($values)->condition('id', $id)->execute();
  }

  /**
   * Deletes an alert.
   */
  public function delete(int $id): void {
    $this->database->delete('hrflow_job_alert')->condition('id', $id)->execute();
  }

  /**
   * Deletes all alerts of a user.
   */
  public function deleteForUser(int $uid): void {
    $this->database->delete('hrflow_job_alert')->condition('uid', $uid)->execute();
  }

  /**
   * Keeps only known, scalar criteria.
   */
  public static function cleanCriteria(array $criteria): array {
    $clean = [];
    foreach (['keywords' => 128, 'category' => 16, 'state' => 16, 'work_arrangement' => 16, 'salary_min' => 10] as $key => $max) {
      $value = trim((string) ($criteria[$key] ?? ''));
      if ($value !== '') {
        $clean[$key] = mb_substr($value, 0, $max);
      }
    }
    return $clean;
  }

}
