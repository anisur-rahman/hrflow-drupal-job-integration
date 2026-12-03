<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Site\Settings;
use Drupal\hrflow_job_import\Exception\ProviderException;

/**
 * Outbound request (SSRF) and application URL policy.
 *
 * Provider endpoints must match the host allowlist from settings.php
 * ($settings['hrflow_allowed_provider_hosts']), which operations controls
 * through the HRFLOW_ALLOWED_PROVIDER_HOSTS environment variable. Admin UI
 * users cannot widen it. Plain HTTP is accepted only for hosts listed in
 * hrflow_allow_insecure_http_hosts (the local mock API).
 */
final class UrlPolicy {

  private const METADATA_HOSTS = ['169.254.169.254', 'metadata.google.internal', 'fd00:ec2::254', '100.100.100.200'];

  public function __construct(
    private readonly Settings $settings,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Validates a URL the integration is about to request.
   *
   * @throws \Drupal\hrflow_job_import\Exception\ProviderException
   */
  public function assertProviderUrl(string $url): void {
    $parts = parse_url($url);
    if ($parts === FALSE || empty($parts['scheme']) || empty($parts['host'])) {
      throw new ProviderException('Provider URL is malformed.');
    }
    if (isset($parts['user']) || isset($parts['pass'])) {
      throw new ProviderException('Credentials must not be embedded in provider URLs.');
    }
    $host = strtolower($parts['host']);
    $scheme = strtolower($parts['scheme']);
    if (in_array($host, self::METADATA_HOSTS, TRUE) || str_starts_with($host, '169.254.')) {
      throw new ProviderException('Requests to cloud metadata endpoints are blocked.');
    }
    if (!$this->hostAllowed($host)) {
      throw new ProviderException(sprintf('Host "%s" is not in the approved provider allowlist (HRFLOW_ALLOWED_PROVIDER_HOSTS).', $host));
    }
    $insecure = $this->settings->get('hrflow_allow_insecure_http_hosts', []);
    if ($scheme !== 'https' && !($scheme === 'http' && in_array($host, $insecure, TRUE))) {
      throw new ProviderException(sprintf('Provider URLs must use HTTPS (host "%s").', $host));
    }
    // Defense in depth: never follow DNS to link-local metadata addresses.
    if (!filter_var($host, FILTER_VALIDATE_IP)) {
      foreach (@gethostbynamel($host) ?: [] as $ip) {
        if (str_starts_with($ip, '169.254.')) {
          throw new ProviderException('Provider host resolves to a link-local address.');
        }
      }
    }
  }

  /**
   * Whether a host matches the settings allowlist ("example.com" or ".example.com").
   */
  public function hostAllowed(string $host): bool {
    $host = strtolower($host);
    foreach ($this->settings->get('hrflow_allowed_provider_hosts', []) as $allowed) {
      $allowed = strtolower(trim((string) $allowed));
      if ($allowed === '') {
        continue;
      }
      if ($host === ltrim($allowed, '.') || (str_starts_with($allowed, '.') && str_ends_with($host, $allowed))) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Validates an application URL shown to applicants.
   *
   * Application URLs are rendered as links, not fetched, so DNS is not
   * resolved; they must still be HTTPS, public-looking and, when the provider
   * restricts them, belong to an approved domain.
   *
   * @param string $url
   *   URL to validate.
   * @param string[] $allowedDomains
   *   Optional provider domain allowlist.
   *
   * @return string|null
   *   Error message, or NULL when valid.
   */
  public function applyUrlError(string $url, array $allowedDomains = []): ?string {
    if ($url === '' || strlen($url) > 2048) {
      return 'Application URL is missing or too long.';
    }
    if (preg_match('/[\x00-\x20"<>\\\\^`{|}]/', $url)) {
      return 'Application URL contains illegal characters.';
    }
    $parts = parse_url($url);
    if ($parts === FALSE || empty($parts['host']) || empty($parts['scheme'])) {
      return 'Application URL is malformed.';
    }
    $settings = $this->configFactory->get('hrflow_job_import.settings');
    $schemes = $settings->get('allowed_apply_url_schemes') ?: ['https'];
    if (!in_array(strtolower($parts['scheme']), $schemes, TRUE)) {
      return sprintf('Application URL scheme "%s" is not allowed.', $parts['scheme']);
    }
    if (isset($parts['user']) || isset($parts['pass'])) {
      return 'Application URL must not contain credentials.';
    }
    $host = strtolower(rtrim($parts['host'], '.'));
    if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) {
      return 'Application URL must use a domain name, not an IP address.';
    }
    if (!str_contains($host, '.') || preg_match('/\.(local|internal|localhost|lan|home|corp)$/', $host)) {
      return 'Application URL must point to a public domain.';
    }
    if (in_array($host, $settings->get('blocked_apply_hosts') ?: [], TRUE) || in_array($host, self::METADATA_HOSTS, TRUE)) {
      return 'Application URL host is blocked.';
    }
    if ($allowedDomains) {
      foreach ($allowedDomains as $domain) {
        if ($host === $domain || str_ends_with($host, '.' . $domain)) {
          return NULL;
        }
      }
      return sprintf('Application URL host "%s" is not an approved domain for this provider.', $host);
    }
    return NULL;
  }

}
