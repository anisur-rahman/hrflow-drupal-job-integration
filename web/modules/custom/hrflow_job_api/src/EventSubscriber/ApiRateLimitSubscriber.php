<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_api\EventSubscriber;

use Drupal\Core\Flood\FloodInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Per-client rate limit for /api/v1 (300 requests per minute per IP).
 *
 * Runs before the page cache so cached responses are limited too. In AWS,
 * WAF rate-based rules provide the outer limit; this is defense in depth.
 */
final class ApiRateLimitSubscriber implements EventSubscriberInterface {

  public const LIMIT = 300;
  public const WINDOW = 60;

  public function __construct(private readonly FloodInterface $flood) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // Before PageCache (priority 200).
    return [KernelEvents::REQUEST => ['onRequest', 250]];
  }

  /**
   * Rejects clients over the limit with HTTP 429.
   */
  public function onRequest(RequestEvent $event): void {
    $request = $event->getRequest();
    if (!$event->isMainRequest() || !str_starts_with($request->getPathInfo(), '/api/v1/')) {
      return;
    }
    $identifier = 'api:' . $request->getClientIp();
    if (!$this->flood->isAllowed('hrflow_job_api', self::LIMIT, self::WINDOW, $identifier)) {
      $event->setResponse(new JsonResponse(
        ['error' => ['status' => 429, 'code' => 'rate_limited', 'message' => 'Too many requests. Try again later.']],
        429,
        ['Retry-After' => (string) self::WINDOW],
      ));
      return;
    }
    $this->flood->register('hrflow_job_api', self::WINDOW, $identifier);
  }

}
