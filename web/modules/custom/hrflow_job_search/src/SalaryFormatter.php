<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_search;

use Drupal\node\NodeInterface;

/**
 * Formats a job's published salary ("$130,000–$175,000 per year").
 */
final class SalaryFormatter {

  private const SYMBOLS = ['USD' => '$', 'CAD' => 'CA$', 'EUR' => '€', 'GBP' => '£', 'AUD' => 'A$'];
  private const PERIODS = ['hour' => 'per hour', 'day' => 'per day', 'week' => 'per week', 'month' => 'per month', 'year' => 'per year'];

  /**
   * Formatted salary or NULL when none is published.
   */
  public static function format(NodeInterface $node): ?string {
    if (!$node->hasField('field_salary_min')) {
      return NULL;
    }
    $min = $node->get('field_salary_min')->value;
    $max = $node->get('field_salary_max')->value;
    if ($min === NULL && $max === NULL) {
      return NULL;
    }
    $currency = (string) ($node->get('field_currency')->value ?: 'USD');
    $period = (string) ($node->get('field_salary_period')->value ?: 'year');
    $decimals = $period === 'hour' ? 2 : 0;
    $symbol = self::SYMBOLS[$currency] ?? $currency . ' ';
    $amount = static fn($v) => $symbol . number_format((float) $v, ((float) $v === floor((float) $v)) ? 0 : $decimals);
    $range = ($min !== NULL && $max !== NULL && (float) $min !== (float) $max) ? $amount($min) . '–' . $amount($max) : $amount($max ?? $min);
    return trim($range . ' ' . (self::PERIODS[$period] ?? ''));
  }

}
