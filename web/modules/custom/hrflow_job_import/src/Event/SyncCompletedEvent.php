<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Event;

use Drupal\Component\EventDispatcher\Event;

/**
 * Dispatched when a synchronization run reaches a final status.
 */
final class SyncCompletedEvent extends Event {

  public function __construct(public readonly array $run) {}

  /**
   * Whether the run failed.
   */
  public function failed(): bool {
    return in_array($this->run['status'], ['failed', 'completed_with_errors'], TRUE);
  }

}
