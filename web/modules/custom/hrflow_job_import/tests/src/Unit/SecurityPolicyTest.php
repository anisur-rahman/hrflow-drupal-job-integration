<?php

declare(strict_types=1);

namespace Drupal\Tests\hrflow_job_import\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Drupal\Core\Site\Settings;
use Drupal\hrflow_job_import\Exception\ProviderException;
use Drupal\hrflow_job_import\Service\HtmlSanitizer;
use Drupal\hrflow_job_import\Service\Redactor;
use Drupal\hrflow_job_import\Service\UrlPolicy;

/**
 * URL policy (SSRF), application URL validation, redaction and HTML safety.
 */
#[Group('hrflow')]
final class SecurityPolicyTest extends NormalizationTestBase {

  /**
   * Policy with a fixed allowlist.
   */
  private function policy(): UrlPolicy {
    return new UrlPolicy(new Settings([
      'hrflow_allowed_provider_hosts' => ['mockapi', '.example-provider.com'],
      'hrflow_allow_insecure_http_hosts' => ['mockapi'],
    ]), $this->configFactory());
  }

  /**
   * Allowlisted hosts pass.
   */
  public function testAllowedProviderUrls(): void {
    $this->policy()->assertProviderUrl('http://mockapi:8000/api/jobs/usajobs');
    $this->policy()->assertProviderUrl('https://api.example-provider.com/v1/jobs');
    $this->addToAssertionCount(2);
  }

  /**
   * SSRF and downgrade attempts are blocked.
   */
  #[DataProvider('blockedProviderUrls')]
  public function testBlockedProviderUrls(string $url): void {
    $this->expectException(ProviderException::class);
    $this->policy()->assertProviderUrl($url);
  }

  /**
   * Cases.
   */
  public static function blockedProviderUrls(): array {
    return [
      'not allowlisted' => ['https://evil.example.org/jobs'],
      'metadata' => ['http://169.254.169.254/latest/meta-data/'],
      'plain http on public host' => ['http://api.example-provider.com/v1/jobs'],
      'credentials in url' => ['https://user:pass@api.example-provider.com/'],
      'suffix trick' => ['https://example-provider.com.evil.org/'],
      'malformed' => ['not a url'],
    ];
  }

  /**
   * Application URL validation.
   */
  #[DataProvider('applyUrls')]
  public function testApplyUrls(string $url, bool $valid, array $domains = []): void {
    $this->assertSame($valid, $this->policy()->applyUrlError($url, $domains) === NULL, $url);
  }

  /**
   * Cases.
   */
  public static function applyUrls(): array {
    return [
      ['https://careers.example.com/job/1', TRUE],
      ['http://careers.example.com/job/1', FALSE],
      ['javascript:alert(1)', FALSE],
      ['https://169.254.169.254/latest', FALSE],
      ['https://localhost/job', FALSE],
      ['https://intranet.corp/job', FALSE],
      ['https://user:pw@careers.example.com/', FALSE],
      ['https://careers.example.com/job/1', TRUE, ['example.com']],
      ['https://careers.other.com/job/1', FALSE, ['example.com']],
      ['https://careers.example.com/"><script>', FALSE],
    ];
  }

  /**
   * Secrets never reach logs.
   */
  public function testRedaction(): void {
    $redacted = Redactor::redact(['client_secret' => 's3cr3t', 'nested' => ['Authorization' => 'Bearer abc'], 'title' => 'ok']);
    $this->assertSame('[REDACTED]', $redacted['client_secret']);
    $this->assertSame('[REDACTED]', $redacted['nested']['Authorization']);
    $this->assertSame('ok', $redacted['title']);
    $this->assertStringNotContainsString('abc123', Redactor::redact('GET https://x/?api_key=abc123&page=2 with Bearer abc123'));
    $this->assertStringNotContainsString('hunter2', Redactor::redact('sftp://bob:hunter2@host/path'));
  }

  /**
   * Scripts, handlers and javascript: URLs are removed from provider HTML.
   */
  public function testHtmlSanitizer(): void {
    $html = (new HtmlSanitizer())->sanitize("&lt;p&gt;Great role&lt;/p&gt;&lt;script&gt;alert('xss')&lt;/script&gt;&lt;img src=x onerror=alert(1)&gt;&lt;a href=\"javascript:alert(2)\"&gt;click&lt;/a&gt;&lt;h1&gt;Title&lt;/h1&gt;", TRUE);
    $this->assertStringContainsString('<p>Great role</p>', $html);
    $this->assertStringNotContainsString('script', $html);
    $this->assertStringNotContainsString('onerror', $html);
    $this->assertStringNotContainsString('javascript:', $html);
    $this->assertStringNotContainsString('<img', $html);
    $this->assertStringContainsString('<h3>Title</h3>', $html);
  }

}
