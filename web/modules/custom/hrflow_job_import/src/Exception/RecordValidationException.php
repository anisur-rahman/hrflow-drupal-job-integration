<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Exception;

/**
 * A single record failed validation and must be quarantined.
 */
final class RecordValidationException extends \InvalidArgumentException {

  /**
   * Constructs the exception.
   *
   * @param string[] $errors
   *   Validation errors.
   */
  public function __construct(public readonly array $errors) {
    parent::__construct(implode('; ', $errors));
  }

}
