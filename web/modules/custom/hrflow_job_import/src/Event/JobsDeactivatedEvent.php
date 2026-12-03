<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Event;

use Drupal\Component\EventDispatcher\Event;

/**
 * Dispatched after jobs are closed, expired or reconciled.
 */
final class JobsDeactivatedEvent extends Event {

  /**
   * Constructs the event.
   *
   * @param int[] $nids
   *   Node IDs.
   * @param string $reason
   *   One of closed, expired or reconciled.
   */
  public function __construct(
    public readonly array $nids,
    public readonly string $reason,
  ) {}

}
