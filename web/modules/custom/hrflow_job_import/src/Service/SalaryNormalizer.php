<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\Core\Config\ConfigFactoryInterface;

/**
 * Normalizes structured or free-text salaries.
 *
 * The published amount, currency and period are kept as-is. Two calculated
 * values (annual minimum/maximum in USD) make salaries comparable across
 * hourly/annual periods and currencies for filtering and sorting. The
 * conversion rates are configuration, documented as approximate, and are
 * never shown to applicants as the official salary.
 */
final class SalaryNormalizer {

  private const PERIODS = [
    'hour' => ['hour', 'hourly', 'hr', 'h', 'per hour', 'per-hour-wage', 'ph', 'hourly rate', 'wage'],
    'day' => ['day', 'daily', 'per day', 'd'],
    'week' => ['week', 'weekly', 'per week', 'wk'],
    'month' => ['month', 'monthly', 'per month', 'mo', 'pm'],
    'year' => ['year', 'yearly', 'annual', 'annually', 'per year', 'per annum', 'pa', 'a', 'y', 'yr', 'per-year-salary', 'salary', 'annum'],
  ];

  private const SYMBOLS = ['$' => 'USD', '€' => 'EUR', '£' => 'GBP', 'C$' => 'CAD', 'CA$' => 'CAD', 'A$' => 'AUD'];

  public function __construct(private readonly ConfigFactoryInterface $configFactory) {}

  /**
   * Normalizes a salary.
   *
   * @param array|string|null $salary
   *   Array with min, max, currency, period and text keys, or free text.
   * @param string $defaultCurrency
   *   Currency assumed when the provider omits it.
   *
   * @return array{min: ?float, max: ?float, currency: ?string, period: ?string, annual_min_usd: ?float, annual_max_usd: ?float}|null
   *   Normalized salary, or NULL when none is published.
   *
   * @throws \InvalidArgumentException
   */
  public function normalize(array|string|null $salary, string $defaultCurrency = 'USD'): ?array {
    if ($salary === NULL || $salary === '' || $salary === []) {
      return NULL;
    }
    if (is_string($salary)) {
      $salary = ['text' => $salary];
    }
    $min = $this->amount($salary['min'] ?? NULL);
    $max = $this->amount($salary['max'] ?? NULL);
    $currency = isset($salary['currency']) && $salary['currency'] !== '' ? strtoupper(trim((string) $salary['currency'])) : NULL;
    $period = isset($salary['period']) && $salary['period'] !== '' ? $this->period((string) $salary['period']) : NULL;

    if ($min === NULL && $max === NULL && !empty($salary['text'])) {
      $parsed = $this->parseText((string) $salary['text']);
      [$min, $max] = [$parsed['min'], $parsed['max']];
      $currency ??= $parsed['currency'];
      $period ??= $parsed['period'];
    }
    if ($min === NULL && $max === NULL) {
      return NULL;
    }
    $min ??= $max;
    $max ??= $min;
    $currency ??= $defaultCurrency;
    // Heuristic when the period is unstated: small numbers are hourly rates.
    $period ??= ($max < 500 ? 'hour' : 'year');

    if ($min < 0 || $max < 0) {
      throw new \InvalidArgumentException('Salary must not be negative.');
    }
    if ($min > $max) {
      throw new \InvalidArgumentException(sprintf('Minimum salary %s exceeds maximum %s.', $min, $max));
    }
    $config = $this->configFactory->get('hrflow_job_import.settings');
    $rates = $config->get('currencies') ?: ['USD' => 1.0];
    if (!isset($rates[$currency])) {
      throw new \InvalidArgumentException(sprintf('Unsupported currency "%s".', $currency));
    }
    $factor = (float) (($config->get('annualization') ?: [])[$period] ?? 1) * (float) $rates[$currency];
    if ($max * $factor > 10000000) {
      throw new \InvalidArgumentException('Salary is implausibly large.');
    }
    return [
      'min' => round($min, 2),
      'max' => round($max, 2),
      'currency' => $currency,
      'period' => $period,
      'annual_min_usd' => round($min * $factor, 2),
      'annual_max_usd' => round($max * $factor, 2),
    ];
  }

  /**
   * Maps a provider period label to hour|day|week|month|year.
   */
  public function period(string $value): string {
    $value = strtolower(trim(str_replace('_', ' ', $value)));
    foreach (self::PERIODS as $period => $aliases) {
      if (in_array($value, $aliases, TRUE)) {
        return $period;
      }
    }
    throw new \InvalidArgumentException(sprintf('Unknown salary period "%s".', $value));
  }

  /**
   * Parses salary text such as "$85K-$110K", "$65-$80/hr" or "GBP 55000-70000 per annum".
   *
   * @return array{min: ?float, max: ?float, currency: ?string, period: ?string}
   *   Parsed parts.
   */
  public function parseText(string $text): array {
    $text = trim(html_entity_decode($text));
    $currency = NULL;
    if (preg_match('/\b(USD|CAD|EUR|GBP|AUD)\b/i', $text, $m)) {
      $currency = strtoupper($m[1]);
    }
    else {
      foreach (self::SYMBOLS as $symbol => $code) {
        if (str_contains($text, $symbol)) {
          $currency = $code;
        }
      }
    }
    $period = NULL;
    if (preg_match('/(?:\/|\bper\s+|\b)(hour|hr|h|year|yr|annum|annual|month|week|day)\b/i', $text, $m)) {
      $period = $this->period(match (strtolower($m[1])) {
        'h', 'hr' => 'hour',
        'yr', 'annum', 'annual' => 'year',
        default => strtolower($m[1]),
      });
    }
    preg_match_all('/(\d[\d,]*(?:\.\d+)?)\s*([kK])?/', $text, $matches, PREG_SET_ORDER);
    $amounts = [];
    foreach ($matches as $match) {
      $amount = (float) str_replace(',', '', $match[1]);
      if (!empty($match[2])) {
        $amount *= 1000;
      }
      $amounts[] = $amount;
    }
    return [
      'min' => $amounts[0] ?? NULL,
      'max' => $amounts[1] ?? ($amounts[0] ?? NULL),
      'currency' => $currency,
      'period' => $period,
    ];
  }

  /**
   * Converts "120,000.00", 120000 or NULL to float.
   */
  private function amount(mixed $value): ?float {
    if ($value === NULL || $value === '') {
      return NULL;
    }
    if (is_string($value)) {
      $value = str_replace([',', '$', ' '], '', $value);
    }
    if (!is_numeric($value)) {
      throw new \InvalidArgumentException(sprintf('Salary amount "%s" is not numeric.', is_scalar($value) ? $value : gettype($value)));
    }
    return (float) $value;
  }

}
