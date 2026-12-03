<?php

declare(strict_types=1);

namespace Drupal\Tests\hrflow_job_import\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for HRFlow import services.
 */
#[Group('hrflow')]
final class SalaryNormalizerTest extends NormalizationTestBase {

  /**
   * Structured and text salaries normalize to annual USD for comparison.
   */
  #[DataProvider('salaries')]
  public function testNormalize(array|string $input, array $expected): void {
    $result = $this->salary()->normalize($input);
    foreach ($expected as $key => $value) {
      $this->assertSame($value, $result[$key], $key);
    }
  }

  /**
   * Cases.
   */
  public static function salaries(): array {
    return [
      'annual usd' => [['min' => 130000, 'max' => 175000, 'currency' => 'USD', 'period' => 'year'], ['period' => 'year', 'annual_min_usd' => 130000.0, 'annual_max_usd' => 175000.0]],
      'hourly annualized' => [['min' => 50, 'max' => 60, 'currency' => 'USD', 'period' => 'Hourly'], ['period' => 'hour', 'annual_min_usd' => 104000.0, 'annual_max_usd' => 124800.0]],
      'gbp converted' => [['min' => 50000, 'max' => 60000, 'currency' => 'GBP', 'period' => 'per-year-salary'], ['currency' => 'GBP', 'annual_max_usd' => 76200.0]],
      'formatted strings' => [['min' => '95,000.00', 'max' => '120,000.00', 'currency' => 'USD', 'period' => 'Yearly'], ['min' => 95000.0, 'max' => 120000.0]],
      'text K range' => ['$85K-$110K', ['min' => 85000.0, 'max' => 110000.0, 'period' => 'year']],
      'text hourly' => ['$65-$80/hr', ['min' => 65.0, 'max' => 80.0, 'period' => 'hour']],
      'text with currency' => ['GBP 55000-70000 per annum', ['currency' => 'GBP', 'period' => 'year']],
      'greenhouse text' => ['$120,000 - $150,000 USD per year', ['min' => 120000.0, 'max' => 150000.0]],
    ];
  }

  /**
   * Missing salaries are allowed and return NULL.
   */
  public function testEmpty(): void {
    $this->assertNull($this->salary()->normalize(NULL));
    $this->assertNull($this->salary()->normalize(''));
  }

  /**
   * Invalid salaries are rejected.
   */
  #[DataProvider('invalid')]
  public function testInvalid(array $input): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->salary()->normalize($input);
  }

  /**
   * Invalid cases.
   */
  public static function invalid(): array {
    return [
      'negative' => [['min' => -5, 'max' => 10, 'currency' => 'USD', 'period' => 'year']],
      'min above max' => [['min' => 250000, 'max' => 120000, 'currency' => 'USD', 'period' => 'year']],
      'unknown currency' => [['min' => 5, 'max' => 10, 'currency' => 'XYZ', 'period' => 'year']],
      'non numeric' => [['min' => 'lots', 'max' => 10, 'currency' => 'USD', 'period' => 'year']],
      'unknown period' => [['min' => 5, 'max' => 10, 'currency' => 'USD', 'period' => 'fortnight']],
    ];
  }

}
