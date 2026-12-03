<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\Core\Flood\FloodInterface;
use Drupal\hrflow_job_import\Entity\JobProviderConfigInterface;
use Drupal\hrflow_job_import\Exception\ProviderException;

/**
 * Client-side rate limiting per provider feed using the Flood API.
 *
 * The flood backend is shared by every web pod and worker (database or
 * Redis), so the limit holds across the cluster.
 */
final class ProviderRateLimiter {

  /**
   * Sleep function, replaceable in tests.
   *
   * @var callable
   */
  private $sleeper = 'usleep';

  public function __construct(private readonly FloodInterface $flood) {}

  /**
   * Waits for a request slot, or throws a retryable exception.
   */
  public function acquire(JobProviderConfigInterface $provider, int $maxWaitSeconds = 10): void {
    $event = 'hrflow_provider_request';
    $identifier = 'provider:' . $provider->id();
    $deadline = microtime(TRUE) + $maxWaitSeconds;
    while (!$this->flood->isAllowed($event, $provider->getRateLimit(), 60, $identifier)) {
      if (microtime(TRUE) >= $deadline) {
        throw new ProviderException(sprintf('Local rate limit of %d requests/minute reached for %s.', $provider->getRateLimit(), $provider->id()), 429, TRUE, 60);
      }
      ($this->sleeper)(250000);
    }
    $this->flood->register($event, 60, $identifier);
  }

  /**
   * Replaces the sleep function (tests).
   */
  public function setSleeper(callable $sleeper): void {
    $this->sleeper = $sleeper;
  }

}
