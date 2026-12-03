<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\State\StateInterface;
use Drupal\hrflow_job_import\Entity\JobProviderConfigInterface;
use Drupal\hrflow_job_import\Exception\InvalidPayloadException;
use Drupal\hrflow_job_import\Exception\ProviderException;
use Drupal\hrflow_job_import\Provider\FetchContext;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\TransferException;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * Hardened HTTP client for provider APIs.
 *
 * - Only allowlisted hosts (UrlPolicy); redirects are never followed.
 * - TLS verification is always on.
 * - Response bodies are read as a stream and capped at max_payload_bytes.
 * - 429/5xx/timeouts are retried with exponential backoff, honouring
 *   Retry-After up to a configured maximum; longer waits are handed back to
 *   the scheduler as a retryable ProviderException.
 * - OAuth 2.0 client-credentials tokens are cached until shortly before
 *   expiry and refreshed once on HTTP 401.
 * - ETag / Last-Modified validators enable conditional requests.
 */
final class JobApiClient {

  private const VALIDATORS_STATE = 'hrflow_job_import.http_validators';

  /**
   * Sleep function, replaceable in tests.
   *
   * @var callable
   */
  private $sleeper = 'sleep';

  public function __construct(
    private readonly ClientInterface $httpClient,
    private readonly UrlPolicy $urlPolicy,
    private readonly CredentialResolver $credentials,
    private readonly ProviderRateLimiter $rateLimiter,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly CacheBackendInterface $cache,
    private readonly StateInterface $state,
    private readonly TimeInterface $time,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * GETs and decodes a JSON document.
   *
   * @param \Drupal\hrflow_job_import\Entity\JobProviderConfigInterface $provider
   *   Provider feed.
   * @param string $url
   *   Absolute URL.
   * @param array<string, scalar> $query
   *   Query parameters.
   * @param \Drupal\hrflow_job_import\Provider\FetchContext|null $context
   *   Run context (timings, validators).
   * @param bool $conditional
   *   Send If-None-Match / If-Modified-Since from the previous run.
   */
  public function getJson(JobProviderConfigInterface $provider, string $url, array $query = [], ?FetchContext $context = NULL, bool $conditional = FALSE): ApiResponse {
    $response = $this->send($provider, $url, $query, $context, $conditional, 'application/json');
    if ($response->notModified) {
      return $response;
    }
    try {
      $data = json_decode((string) $response->data, TRUE, 64, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
    }
    catch (\JsonException $e) {
      throw new InvalidPayloadException(sprintf('Provider returned invalid JSON: %s', $e->getMessage()), $e);
    }
    if (!is_array($data)) {
      throw new InvalidPayloadException('Provider JSON must be an object or array.');
    }
    return new ApiResponse($response->status, $response->headers, $data, $response->timeMs);
  }

  /**
   * Downloads a (potentially large) file to a local path.
   */
  public function download(JobProviderConfigInterface $provider, string $url, string $destination, ?FetchContext $context = NULL, bool $conditional = FALSE, string $accept = '*/*'): ApiResponse {
    $response = $this->send($provider, $url, [], $context, $conditional, $accept, $destination);
    return $response;
  }

  /**
   * Authentication headers for a provider.
   *
   * @return array<string, string>
   *   Headers.
   */
  public function authHeaders(JobProviderConfigInterface $provider, bool $refresh = FALSE): array {
    $auth = $provider->getAuth();
    return match ($auth['method']) {
      'api_key' => [($auth['header_name'] ?: 'X-API-Key') => $this->credentials->resolve($auth['credential_ref'] ?? '')],
      'bearer' => ['Authorization' => 'Bearer ' . $this->credentials->resolve($auth['credential_ref'] ?? '')],
      'basic' => ['Authorization' => 'Basic ' . base64_encode($this->basicCredentials($auth))],
      'oauth2_client_credentials' => ['Authorization' => 'Bearer ' . $this->oauthToken($provider, $refresh)],
      default => [],
    };
  }

  /**
   * Replaces the sleep function (tests).
   */
  public function setSleeper(callable $sleeper): void {
    $this->sleeper = $sleeper;
  }

  /**
   * Commits HTTP validators collected during a successful run.
   */
  public function commitValidators(string $providerId, FetchContext $context): void {
    if (!$context->validators) {
      return;
    }
    $all = $this->state->get(self::VALIDATORS_STATE, []);
    $all[$providerId] = $context->validators + ($all[$providerId] ?? []);
    $this->state->set(self::VALIDATORS_STATE, $all);
  }

  /**
   * Forgets validators so the next request downloads everything.
   */
  public function resetValidators(string $providerId): void {
    $all = $this->state->get(self::VALIDATORS_STATE, []);
    unset($all[$providerId]);
    $this->state->set(self::VALIDATORS_STATE, $all);
  }

  /**
   * Sends a GET request with retries, size limits and auth.
   */
  private function send(JobProviderConfigInterface $provider, string $url, array $query, ?FetchContext $context, bool $conditional, string $accept, ?string $sink = NULL): ApiResponse {
    $this->urlPolicy->assertProviderUrl($url);
    $settings = $this->configFactory->get('hrflow_job_import.settings');
    $maxAttempts = max(1, (int) $settings->get('http_max_attempts'));
    $maxRetryAfter = (int) $settings->get('max_retry_after_seconds');
    $validatorKey = hash('sha256', $url . '?' . http_build_query($query));
    $refreshed = FALSE;

    for ($attempt = 1; ; $attempt++) {
      $headers = [
        'Accept' => $accept,
        'User-Agent' => 'HRFlowCareerConnect/1.0 (+https://github.com/anisur-rahman/hrflow-drupal-job-integration)',
      ] + $this->authHeaders($provider, $refreshed);
      if ($conditional) {
        $previous = $this->state->get(self::VALIDATORS_STATE, [])[$provider->id()][$validatorKey] ?? NULL;
        if (!empty($previous['etag'])) {
          $headers['If-None-Match'] = $previous['etag'];
        }
        elseif (!empty($previous['last_modified'])) {
          $headers['If-Modified-Since'] = $previous['last_modified'];
        }
      }
      $this->rateLimiter->acquire($provider);
      $started = hrtime(TRUE);
      try {
        $response = $this->httpClient->request('GET', $url, [
          'query' => $query,
          'headers' => $headers,
          'timeout' => $provider->getTimeout(),
          'connect_timeout' => min(10, $provider->getTimeout()),
          'allow_redirects' => FALSE,
          'http_errors' => FALSE,
          'verify' => TRUE,
          'stream' => TRUE,
          'decode_content' => TRUE,
        ]);
      }
      catch (TransferException $e) {
        $elapsed = (int) ((hrtime(TRUE) - $started) / 1e6);
        $context?->recordResponse(0, $elapsed);
        if ($attempt < $maxAttempts) {
          ($this->sleeper)($this->backoff($attempt));
          continue;
        }
        throw new ProviderException('Network error contacting provider: ' . Redactor::redact($e->getMessage()), 0, TRUE, NULL, $e);
      }
      catch (GuzzleException $e) {
        throw new ProviderException('HTTP client error: ' . Redactor::redact($e->getMessage()), 0, FALSE, NULL, $e);
      }
      $status = $response->getStatusCode();
      $flatHeaders = [];
      foreach ($response->getHeaders() as $name => $values) {
        $flatHeaders[strtolower($name)] = (string) reset($values);
      }

      if ($status === 304) {
        $elapsed = (int) ((hrtime(TRUE) - $started) / 1e6);
        $context?->recordResponse($status, $elapsed);
        if ($context) {
          $context->notModified = TRUE;
        }
        return new ApiResponse($status, $flatHeaders, NULL, $elapsed, TRUE);
      }
      if ($status === 401 && !$refreshed && $provider->getAuth()['method'] === 'oauth2_client_credentials') {
        $refreshed = TRUE;
        $this->cache->delete($this->tokenCacheId($provider));
        continue;
      }
      if ($status >= 200 && $status < 300) {
        $body = $this->readBody($response, (int) $settings->get('max_payload_bytes'), $sink);
        $elapsed = (int) ((hrtime(TRUE) - $started) / 1e6);
        $context?->recordResponse($status, $elapsed);
        if ($context && (isset($flatHeaders['etag']) || isset($flatHeaders['last-modified']))) {
          $context->validators[$validatorKey] = [
            'etag' => $flatHeaders['etag'] ?? '',
            'last_modified' => $flatHeaders['last-modified'] ?? '',
          ];
        }
        return new ApiResponse($status, $flatHeaders, $sink ? NULL : $body, $elapsed, FALSE, $sink);
      }

      $elapsed = (int) ((hrtime(TRUE) - $started) / 1e6);
      $context?->recordResponse($status, $elapsed);
      $retryAfter = $this->parseRetryAfter($flatHeaders['retry-after'] ?? NULL);
      $exception = ProviderException::fromStatus($status, '', $retryAfter);
      if (!$exception->retryable || $attempt >= $maxAttempts) {
        throw $exception;
      }
      $delay = $retryAfter ?? $this->backoff($attempt);
      if ($delay > $maxRetryAfter) {
        // Too long to wait inline; the scheduler retries the run later.
        throw $exception;
      }
      $this->logger->notice('Provider @provider returned HTTP @status; retrying in @delay s (attempt @attempt).', [
        '@provider' => $provider->id(),
        '@status' => $status,
        '@delay' => $delay,
        '@attempt' => $attempt,
      ]);
      ($this->sleeper)($delay);
    }
  }

  /**
   * Reads a streamed body without exceeding the size limit.
   */
  private function readBody(ResponseInterface $response, int $maxBytes, ?string $sink): string {
    $declared = (int) $response->getHeaderLine('Content-Length');
    if ($declared > $maxBytes) {
      throw new InvalidPayloadException(sprintf('Response of %d bytes exceeds the %d byte limit.', $declared, $maxBytes));
    }
    $stream = $response->getBody();
    $handle = $sink ? fopen($sink, 'wb') : NULL;
    if ($sink && !$handle) {
      throw new ProviderException('Cannot write download file.');
    }
    $buffer = '';
    $read = 0;
    try {
      while (!$stream->eof()) {
        $chunk = $stream->read(65536);
        $read += strlen($chunk);
        if ($read > $maxBytes) {
          throw new InvalidPayloadException(sprintf('Response exceeds the %d byte limit.', $maxBytes));
        }
        if ($handle) {
          fwrite($handle, $chunk);
        }
        else {
          $buffer .= $chunk;
        }
      }
    }
    finally {
      if ($handle) {
        fclose($handle);
      }
      $stream->close();
    }
    return $buffer;
  }

  /**
   * Exponential backoff in seconds (1, 2, 4, ... capped at 30).
   */
  private function backoff(int $attempt): int {
    return (int) min(30, 2 ** ($attempt - 1));
  }

  /**
   * Parses Retry-After (seconds or HTTP-date).
   */
  private function parseRetryAfter(?string $value): ?int {
    if ($value === NULL || $value === '') {
      return NULL;
    }
    if (ctype_digit($value)) {
      return (int) $value;
    }
    $timestamp = strtotime($value);
    return $timestamp ? max(0, $timestamp - $this->time->getCurrentTime()) : NULL;
  }

  /**
   * Fetches or reuses an OAuth 2.0 client-credentials token.
   */
  private function oauthToken(JobProviderConfigInterface $provider, bool $refresh): string {
    $cid = $this->tokenCacheId($provider);
    if (!$refresh && ($cached = $this->cache->get($cid))) {
      return $cached->data;
    }
    $auth = $provider->getAuth();
    $tokenUrl = $auth['token_url'] ?? '';
    $this->urlPolicy->assertProviderUrl($tokenUrl);
    try {
      $response = $this->httpClient->request('POST', $tokenUrl, [
        'form_params' => array_filter([
          'grant_type' => 'client_credentials',
          'client_id' => $this->credentials->resolve($auth['client_id_ref'] ?? ''),
          'client_secret' => $this->credentials->resolve($auth['client_secret_ref'] ?? ''),
          'scope' => $auth['scope'] ?? '',
        ]),
        'headers' => ['Accept' => 'application/json'],
        'timeout' => $provider->getTimeout(),
        'allow_redirects' => FALSE,
        'http_errors' => FALSE,
        'verify' => TRUE,
      ]);
    }
    catch (GuzzleException $e) {
      throw new ProviderException('Token endpoint unreachable: ' . Redactor::redact($e->getMessage()), 0, TRUE, NULL, $e);
    }
    if ($response->getStatusCode() !== 200) {
      throw ProviderException::fromStatus($response->getStatusCode() === 400 ? 401 : $response->getStatusCode(), 'Token request rejected.');
    }
    $data = json_decode((string) $response->getBody(), TRUE);
    if (!is_array($data) || empty($data['access_token']) || !is_string($data['access_token'])) {
      throw new InvalidPayloadException('Token endpoint returned no access_token.');
    }
    $ttl = max(60, (int) ($data['expires_in'] ?? 3600));
    $this->cache->set($cid, $data['access_token'], $this->time->getCurrentTime() + $ttl - 60, ['hrflow_job_provider:' . $provider->id()]);
    return $data['access_token'];
  }

  /**
   * Cache ID for a provider token.
   */
  private function tokenCacheId(JobProviderConfigInterface $provider): string {
    return 'hrflow_job_import:oauth_token:' . $provider->id();
  }

  /**
   * Builds "user:password" for HTTP Basic.
   */
  private function basicCredentials(array $auth): string {
    $secret = $this->credentials->resolve($auth['credential_ref'] ?? '');
    // A reference may hold "user:password"; otherwise combine with username.
    return str_contains($secret, ':') ? $secret : ($auth['username'] ?? '') . ':' . $secret;
  }

}
