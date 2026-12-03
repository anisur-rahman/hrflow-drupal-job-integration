<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Provider;

/**
 * Result of a provider connection test.
 */
final class ConnectionTestResult {

  public function __construct(
    public readonly bool $success,
    public readonly string $message,
    public readonly int $httpStatus = 0,
    public readonly int $responseTimeMs = 0,
    public readonly ?int $sampleCount = NULL,
  ) {}

}
