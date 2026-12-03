<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Exception;

/**
 * A provider could not be read (network, HTTP, authentication or payload).
 */
class ProviderException extends \RuntimeException {

  public function __construct(
    string $message,
    public readonly int $httpStatus = 0,
    public readonly bool $retryable = FALSE,
    public readonly ?int $retryAfter = NULL,
    ?\Throwable $previous = NULL,
  ) {
    parent::__construct($message, $httpStatus, $previous);
  }

  /**
   * Builds an exception from an HTTP status code.
   */
  public static function fromStatus(int $status, string $detail = '', ?int $retryAfter = NULL): static {
    $message = match (TRUE) {
      $status === 401 => 'Authentication failed (HTTP 401). Check the credential reference or token endpoint.',
      $status === 403 => 'Access denied by the provider (HTTP 403). The integration has been stopped for this run.',
      $status === 404 => 'Endpoint not found (HTTP 404). Verify the provider endpoint configuration.',
      $status === 429 => 'Rate limited by the provider (HTTP 429).',
      $status >= 500 => sprintf('Provider error (HTTP %d).', $status),
      default => sprintf('Unexpected HTTP status %d.', $status),
    };
    $retryable = $status === 429 || $status >= 500 || $status === 408;
    return new static(trim($message . ' ' . $detail), $status, $retryable, $retryAfter);
  }

}
