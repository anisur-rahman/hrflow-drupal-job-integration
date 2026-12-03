<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_core\Enum;

/**
 * Lifecycle statuses stored in field_job_status.
 */
enum JobStatus: string {

  case Imported = 'imported';
  case Validated = 'validated';
  case Published = 'published';
  case Updated = 'updated';
  case Closed = 'closed';
  case Expired = 'expired';
  case Archived = 'archived';
  case Failed = 'failed';
  case Quarantined = 'quarantined';

  /**
   * Statuses that may be shown to the public.
   *
   * @return string[]
   *   Status values.
   */
  public static function publicValues(): array {
    return [self::Published->value, self::Updated->value];
  }

  /**
   * Whether a job in this status should be published.
   */
  public function isPublic(): bool {
    return in_array($this->value, self::publicValues(), TRUE);
  }

  /**
   * Whether this status represents a terminal, inactive job.
   */
  public function isInactive(): bool {
    return in_array($this, [self::Closed, self::Expired, self::Archived], TRUE);
  }

}
