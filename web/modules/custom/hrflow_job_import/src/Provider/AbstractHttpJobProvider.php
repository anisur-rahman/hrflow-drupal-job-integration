<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Provider;

use Drupal\hrflow_job_import\Exception\InvalidPayloadException;
use Drupal\hrflow_job_import\Exception\ProviderException;
use Drupal\hrflow_job_import\Service\ApiResponse;

/**
 * Template for paginated JSON REST APIs.
 *
 * Subclasses describe the first request, where records live in a page and
 * how to reach the next page; this class handles authentication, rate
 * limiting, conditional requests, page limits and snapshot completeness.
 */
abstract class AbstractHttpJobProvider extends AbstractJobProvider {

  /**
   * Query for the first page.
   *
   * @return array<string, scalar>
   *   Query parameters.
   */
  abstract protected function firstPageQuery(FetchContext $context): array;

  /**
   * Extracts the record list from a page, validating the envelope.
   *
   * @throws \Drupal\hrflow_job_import\Exception\InvalidPayloadException
   */
  abstract protected function extractRecords(array $payload): array;

  /**
   * Returns [url, query] for the next page, or NULL when done.
   *
   * @return array{0: string, 1: array}|null
   *   Next request.
   */
  abstract protected function nextPage(array $payload, ApiResponse $response, string $url, array $query): ?array;

  /**
   * Hook for adapters that need page-level data (base URLs, etc.).
   */
  protected function onPage(array $payload): void {}

  /**
   * {@inheritdoc}
   */
  public function fetch(FetchContext $context): \Generator {
    $provider = $this->getProvider();
    $url = $this->endpointUrl();
    $query = $this->firstPageQuery($context);
    $next = [$url, $query];
    while ($next !== NULL) {
      [$url, $query] = $next;
      if ($context->pages >= $context->maxPages) {
        // More pages exist than we are allowed to read: not a complete snapshot.
        $context->notes[] = sprintf('Stopped after the configured maximum of %d pages.', $context->maxPages);
        return;
      }
      $response = $this->apiClient->getJson($provider, $url, $query, $context, $context->conditional && $context->pages === 0);
      if ($response->notModified) {
        $context->notes[] = 'Provider reported no changes (HTTP 304).';
        return;
      }
      $payload = $response->data;
      $records = $this->extractRecords($payload);
      $this->onPage($payload);
      $context->pages++;
      foreach ($records as $record) {
        if (!is_array($record)) {
          throw new InvalidPayloadException('Provider returned a non-object record.');
        }
        yield $record;
      }
      $next = $this->nextPage($payload, $response, $url, $query);
      if ($next !== NULL && $next[0] !== $url) {
        // Next links come from the provider: re-check them against the allowlist.
        $this->urlPolicy->assertProviderUrl($next[0]);
      }
    }
    $context->complete = TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function testConnection(): ConnectionTestResult {
    $context = new FetchContext('full', NULL, TRUE, 1);
    try {
      $response = $this->apiClient->getJson($this->getProvider(), $this->endpointUrl(), $this->firstPageQuery($context), $context);
      $count = count($this->extractRecords($response->data));
      return new ConnectionTestResult(TRUE, sprintf('Connected and authenticated. First page returned %d record(s).', $count), $response->status, $response->timeMs, $count);
    }
    catch (ProviderException $e) {
      return new ConnectionTestResult(FALSE, $e->getMessage(), $e->httpStatus, $context->averageResponseTime());
    }
  }

  /**
   * Page size, falling back to an adapter default.
   */
  protected function pageSize(int $default): int {
    $size = $this->getProvider()->getPageSize();
    return $size > 0 ? min($size, 500) : $default;
  }

  /**
   * Validates that a payload key holds a list.
   */
  protected function requireList(mixed $value, string $label): array {
    if (!is_array($value) || ($value !== [] && !array_is_list($value))) {
      throw new InvalidPayloadException(sprintf('Response is missing the "%s" record list.', $label));
    }
    return $value;
  }

}
