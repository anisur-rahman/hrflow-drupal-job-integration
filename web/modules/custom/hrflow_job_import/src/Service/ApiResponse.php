<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

/**
 * A provider HTTP response after size limiting and decoding.
 */
final class ApiResponse {

  /**
   * Constructs the response value object.
   *
   * @param int $status
   *   HTTP status.
   * @param array<string, string> $headers
   *   Lower-cased header names => first value.
   * @param mixed $data
   *   Decoded JSON (NULL for downloads and 304 responses).
   * @param int $timeMs
   *   Response time.
   * @param bool $notModified
   *   TRUE for 304 responses.
   * @param string|null $path
   *   Local file for downloads.
   */
  public function __construct(
    public readonly int $status,
    public readonly array $headers,
    public readonly mixed $data,
    public readonly int $timeMs,
    public readonly bool $notModified = FALSE,
    public readonly ?string $path = NULL,
  ) {}

  /**
   * Returns a header value.
   */
  public function header(string $name): ?string {
    return $this->headers[strtolower($name)] ?? NULL;
  }

}
