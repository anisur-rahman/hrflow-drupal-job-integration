<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

/**
 * SHA-256 checksum over normalized business fields.
 *
 * Fields are taken in a fixed order, nested keys are sorted recursively and
 * volatile values (sync timestamps, run IDs, last-seen dates, provider
 * update timestamps) are excluded, so an unchanged job always produces the
 * same checksum regardless of when or in which order it was received.
 */
final class JobChecksumGenerator {

  public const BUSINESS_FIELDS = [
    'external_id',
    'requisition_number',
    'title',
    'organization',
    'department',
    'categories',
    'description',
    'responsibilities',
    'required_qualifications',
    'preferred_qualifications',
    'skills',
    'education',
    'experience_level',
    'locations',
    'salary',
    'employment_type',
    'work_arrangement',
    'security_clearance',
    'posted_date',
    'closing_at',
    'apply_url',
    'status',
    'featured',
  ];

  /**
   * Generates the checksum.
   */
  public function generate(array $job): string {
    $subset = [];
    foreach (self::BUSINESS_FIELDS as $field) {
      $value = $job[$field] ?? NULL;
      if (in_array($field, ['categories', 'skills'], TRUE) && is_array($value)) {
        $value = array_map('mb_strtolower', $value);
        sort($value);
      }
      $subset[$field] = $this->canonicalize($value);
    }
    return hash('sha256', json_encode($subset, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
  }

  /**
   * Recursively sorts associative keys and normalizes scalars.
   */
  private function canonicalize(mixed $value): mixed {
    if (is_array($value)) {
      if (!array_is_list($value)) {
        ksort($value);
      }
      return array_map(fn($item) => $this->canonicalize($item), $value);
    }
    if (is_float($value) || is_int($value)) {
      return round((float) $value, 2);
    }
    if (is_string($value)) {
      return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }
    return $value;
  }

}
