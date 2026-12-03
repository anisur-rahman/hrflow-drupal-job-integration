<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_saved;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Database\Connection;

/**
 * Stores saved jobs per user.
 */
final class SavedJobRepository {

  public function __construct(
    private readonly Connection $database,
    private readonly TimeInterface $time,
    private readonly CacheTagsInvalidatorInterface $cacheTagsInvalidator,
  ) {}

  /**
   * Whether a user saved a job.
   */
  public function isSaved(int $uid, int $nid): bool {
    return (bool) $this->database->select('hrflow_saved_job', 's')->condition('uid', $uid)->condition('nid', $nid)->countQuery()->execute()->fetchField();
  }

  /**
   * Saves a job (idempotent).
   */
  public function save(int $uid, int $nid): void {
    $this->database->merge('hrflow_saved_job')->keys(['uid' => $uid, 'nid' => $nid])->insertFields(['uid' => $uid, 'nid' => $nid, 'created' => $this->time->getCurrentTime()])->execute();
    $this->cacheTagsInvalidator->invalidateTags(['hrflow_saved_job:' . $uid]);
  }

  /**
   * Removes a saved job.
   */
  public function remove(int $uid, int $nid): void {
    $this->database->delete('hrflow_saved_job')->condition('uid', $uid)->condition('nid', $nid)->execute();
    $this->cacheTagsInvalidator->invalidateTags(['hrflow_saved_job:' . $uid]);
  }

  /**
   * Toggles a saved job; returns the new state.
   */
  public function toggle(int $uid, int $nid): bool {
    if ($this->isSaved($uid, $nid)) {
      $this->remove($uid, $nid);
      return FALSE;
    }
    $this->save($uid, $nid);
    return TRUE;
  }

  /**
   * Saved jobs of a user, newest first.
   *
   * @return array<int, int>
   *   Saved timestamp keyed by node ID.
   */
  public function forUser(int $uid): array {
    return $this->database->select('hrflow_saved_job', 's')->fields('s', ['nid', 'created'])->condition('uid', $uid)->orderBy('created', 'DESC')->execute()->fetchAllKeyed();
  }

  /**
   * Deletes all rows for a node or user.
   */
  public function deleteBy(string $column, int $id): void {
    $this->database->delete('hrflow_saved_job')->condition($column, $id)->execute();
  }

}
