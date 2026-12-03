<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Tracks provider health in the State API.
 */
final class ProviderHealth {

  use StringTranslationTrait;

  private const KEY = 'hrflow_job_import.provider_health';

  public function __construct(
    private readonly StateInterface $state,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Health record for one provider.
   *
   * @return array{status: string, last_success: int, last_failure: int, last_error: string, last_response_ms: int, consecutive_failures: int, next_attempt: int}
   *   Health data.
   */
  public function get(string $providerId): array {
    $all = $this->state->get(self::KEY, []);
    return ($all[$providerId] ?? []) + [
      'status' => 'unknown',
      'last_success' => 0,
      'last_failure' => 0,
      'last_error' => '',
      'last_response_ms' => 0,
      'consecutive_failures' => 0,
      'next_attempt' => 0,
    ];
  }

  /**
   * Health for every provider.
   *
   * @return array<string, array>
   *   Keyed by provider ID.
   */
  public function all(): array {
    return $this->state->get(self::KEY, []);
  }

  /**
   * Records a successful fetch.
   */
  public function recordSuccess(string $providerId, int $responseMs): void {
    $this->update($providerId, [
      'status' => 'healthy',
      'last_success' => $this->time->getCurrentTime(),
      'last_response_ms' => $responseMs,
      'consecutive_failures' => 0,
      'next_attempt' => 0,
      'last_error' => '',
    ]);
  }

  /**
   * Records a failed fetch and schedules the next attempt with backoff.
   */
  public function recordFailure(string $providerId, string $error, int $nextAttempt): void {
    $current = $this->get($providerId);
    $failures = $current['consecutive_failures'] + 1;
    $this->update($providerId, [
      'status' => $failures >= 3 ? 'down' : 'degraded',
      'last_failure' => $this->time->getCurrentTime(),
      'last_error' => mb_substr(Redactor::redact($error), 0, 500),
      'consecutive_failures' => $failures,
      'next_attempt' => $nextAttempt,
    ]);
  }

  /**
   * Human readable status.
   */
  public function label(string $status): TranslatableMarkup {
    return match ($status) {
      'healthy' => $this->t('Healthy'),
      'degraded' => $this->t('Degraded (retrying)'),
      'down' => $this->t('Down'),
      default => $this->t('Unknown'),
    };
  }

  /**
   * Merges values into the provider record.
   */
  private function update(string $providerId, array $values): void {
    $all = $this->state->get(self::KEY, []);
    $all[$providerId] = $values + ($all[$providerId] ?? []);
    $this->state->set(self::KEY, $all);
  }

}
