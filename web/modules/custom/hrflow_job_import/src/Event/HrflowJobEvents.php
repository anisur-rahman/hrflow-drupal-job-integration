<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Event;

/**
 * Event names dispatched by the import pipeline.
 */
final class HrflowJobEvents {

  /**
   * A job node was created or updated by the pipeline.
   */
  public const JOB_SAVED = 'hrflow_job_import.job_saved';

  /**
   * Jobs were closed, expired or reconciled (unpublished).
   */
  public const JOBS_DEACTIVATED = 'hrflow_job_import.jobs_deactivated';

  /**
   * A synchronization run finished (successfully or not).
   */
  public const SYNC_COMPLETED = 'hrflow_job_import.sync_completed';

}
