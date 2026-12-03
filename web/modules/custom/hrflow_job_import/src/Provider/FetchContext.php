<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Provider;

/**
 * Mutable state shared between the sync manager and an adapter for one run.
 */
final class FetchContext {

  /**
   * Pages read so far.
   */
  public int $pages = 0;

  /**
   * TRUE when an authoritative snapshot was read completely.
   */
  public bool $complete = FALSE;

  /**
   * TRUE when the provider answered 304 Not Modified.
   */
  public bool $notModified = FALSE;

  /**
   * Last HTTP status code.
   */
  public int $httpStatus = 0;

  /**
   * Accumulated response time in milliseconds.
   */
  public int $responseTimeMs = 0;

  /**
   * Number of timed requests.
   */
  public int $requests = 0;

  /**
   * Files consumed by file based providers (archived after success).
   *
   * @var string[]
   */
  public array $files = [];

  /**
   * HTTP validators (ETag / Last-Modified) committed only after success.
   *
   * @var array<string, array{etag: string, last_modified: string}>
   */
  public array $validators = [];

  /**
   * Free-form adapter notes recorded on the run.
   *
   * @var string[]
   */
  public array $notes = [];

  public function __construct(
    public readonly string $mode = 'full',
    public readonly ?\DateTimeImmutable $since = NULL,
    public readonly bool $dryRun = FALSE,
    public readonly int $maxPages = 100,
    public readonly bool $conditional = FALSE,
  ) {}

  /**
   * Whether this run requests only changed records.
   */
  public function isIncremental(): bool {
    return $this->mode === 'incremental' && $this->since !== NULL;
  }

  /**
   * Records the timing and status of one HTTP response.
   */
  public function recordResponse(int $status, int $timeMs): void {
    $this->httpStatus = $status;
    $this->responseTimeMs += $timeMs;
    $this->requests++;
  }

  /**
   * Average response time in milliseconds.
   */
  public function averageResponseTime(): int {
    return $this->requests ? (int) round($this->responseTimeMs / $this->requests) : 0;
  }

}
