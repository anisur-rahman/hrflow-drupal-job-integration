<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

/**
 * Parses provider dates in many formats and converts them to UTC.
 *
 * Naive dates ("2026-12-31", "12/31/2026") are interpreted in the provider's
 * time zone. Closing dates without a time close at the end of that day in
 * the provider's time zone, then are stored in UTC.
 */
final class DateNormalizer {

  public const STORAGE_DATE = 'Y-m-d';
  public const STORAGE_DATETIME = 'Y-m-d\TH:i:s';

  private const NAIVE_FORMATS = ['!Y-m-d', '!m/d/Y', '!d-m-Y', '!d.m.Y', '!F j, Y', '!F d, Y', '!M j, Y', '!j F Y', '!Y/m/d'];

  /**
   * Parses a value into an immutable date time.
   *
   * @param mixed $value
   *   ISO 8601 string, naive date, epoch seconds or epoch milliseconds.
   * @param string $timezone
   *   Provider time zone for values without an offset.
   * @param bool $endOfDay
   *   For date-only values, use 23:59:59 instead of 00:00:00.
   *
   * @return \DateTimeImmutable|null
   *   NULL for empty values.
   *
   * @throws \InvalidArgumentException
   *   For values that cannot be parsed.
   */
  public function parse(mixed $value, string $timezone = 'UTC', bool $endOfDay = FALSE): ?\DateTimeImmutable {
    if ($value === NULL || $value === '' || $value === FALSE) {
      return NULL;
    }
    $tz = new \DateTimeZone($timezone);
    if (is_int($value) || is_float($value) || (is_string($value) && ctype_digit($value))) {
      $number = (int) $value;
      // Milliseconds since epoch (Lever) vs. seconds.
      $seconds = $number > 100000000000 ? intdiv($number, 1000) : $number;
      if ($seconds < 0 || $seconds > 4102444800) {
        throw new \InvalidArgumentException(sprintf('Timestamp %s is out of range.', $value));
      }
      return (new \DateTimeImmutable('@' . $seconds))->setTimezone(new \DateTimeZone('UTC'));
    }
    if (!is_string($value)) {
      throw new \InvalidArgumentException('Date value must be a string or number.');
    }
    $value = trim($value);
    foreach (self::NAIVE_FORMATS as $format) {
      $date = \DateTimeImmutable::createFromFormat($format, $value, $tz);
      $errors = \DateTimeImmutable::getLastErrors();
      if ($date && (!$errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
        return $endOfDay ? $date->setTime(23, 59, 59) : $date;
      }
    }
    // Full ISO 8601 / RFC 3339 with time (and usually an offset).
    if (preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?$/', $value)) {
      try {
        $date = new \DateTimeImmutable($value, $tz);
      }
      catch (\Exception $e) {
        throw new \InvalidArgumentException(sprintf('Invalid date "%s".', $value), 0, $e);
      }
      [$y, $m, $d] = array_map('intval', explode('-', substr($value, 0, 10)));
      if (!checkdate($m, $d, $y)) {
        throw new \InvalidArgumentException(sprintf('Invalid calendar date "%s".', $value));
      }
      return $date;
    }
    throw new \InvalidArgumentException(sprintf('Unrecognized date format "%s".', mb_substr($value, 0, 40)));
  }

  /**
   * Returns a Y-m-d date in the provider time zone.
   */
  public function toDate(mixed $value, string $timezone): ?string {
    $date = $this->parse($value, $timezone);
    return $date?->setTimezone(new \DateTimeZone($timezone))->format(self::STORAGE_DATE);
  }

  /**
   * Returns a UTC datetime in Drupal storage format.
   */
  public function toUtc(mixed $value, string $timezone, bool $endOfDay = FALSE): ?string {
    $date = $this->parse($value, $timezone, $endOfDay);
    return $date?->setTimezone(new \DateTimeZone('UTC'))->format(self::STORAGE_DATETIME);
  }

}
