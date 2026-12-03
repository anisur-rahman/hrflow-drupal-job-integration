<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Event;

use Drupal\Component\EventDispatcher\Event;
use Drupal\node\NodeInterface;

/**
 * Dispatched after the importer creates or updates a job.
 */
final class JobSavedEvent extends Event {

  public function __construct(
    public readonly NodeInterface $node,
    public readonly string $result,
    public readonly array $job,
    public readonly int $runId,
  ) {}

}
