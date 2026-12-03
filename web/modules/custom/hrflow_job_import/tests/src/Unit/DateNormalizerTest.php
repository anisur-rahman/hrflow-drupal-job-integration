<?php

declare(strict_types=1);

namespace Drupal\Tests\hrflow_job_import\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Drupal\hrflow_job_import\Service\DateNormalizer;
use Drupal\Tests\UnitTestCase;

/**
 * Tests for HRFlow import services.
 */
#[Group('hrflow')]
final class DateNormalizerTest extends UnitTestCase {

  /**
   * Provider formats parse to the same calendar date.
   */
  #[DataProvider('formats')]
  public function testToDate(mixed $input, string $timezone, string $expected): void {
    $this->assertSame($expected, (new DateNormalizer())->toDate($input, $timezone));
  }

  /**
   * Cases.
   */
  public static function formats(): array {
    return [
      'iso date' => ['2026-12-31', 'UTC', '2026-12-31'],
      'us date' => ['12/31/2026', 'America/New_York', '2026-12-31'],
      'eu date' => ['31-12-2026', 'Europe/London', '2026-12-31'],
      'long' => ['December 31, 2026', 'America/Chicago', '2026-12-31'],
      'epoch seconds' => [1798675200, 'UTC', '2026-12-31'],
      'epoch ms' => [1798675200000, 'UTC', '2026-12-31'],
      'iso with offset' => ['2026-12-31T09:00:00-05:00', 'America/New_York', '2026-12-31'],
    ];
  }

  /**
   * Closing dates end at 23:59:59 in the provider time zone, stored in UTC.
   */
  public function testClosingEndOfDayInProviderTimezone(): void {
    $normalizer = new DateNormalizer();
    $this->assertSame('2027-01-01T04:59:59', $normalizer->toUtc('2026-12-31', 'America/New_York', TRUE));
    $this->assertSame('2026-12-31T23:59:59', $normalizer->toUtc('2026-12-31', 'UTC', TRUE));
    $this->assertSame('2026-12-31T22:59:59', $normalizer->toUtc('2026-12-31', 'Europe/Berlin', TRUE));
  }

  /**
   * Invalid dates are rejected.
   */
  #[DataProvider('invalid')]
  public function testInvalid(string $input): void {
    $this->expectException(\InvalidArgumentException::class);
    (new DateNormalizer())->parse($input);
  }

  /**
   * Invalid cases.
   */
  public static function invalid(): array {
    return [['not-a-date'], ['2026-02-30'], ['2026-13-01T00:00:00Z']];
  }

  /**
   * Empty values are NULL.
   */
  public function testEmpty(): void {
    $this->assertNull((new DateNormalizer())->toDate(NULL, 'UTC'));
    $this->assertNull((new DateNormalizer())->toUtc('', 'UTC'));
  }

}
