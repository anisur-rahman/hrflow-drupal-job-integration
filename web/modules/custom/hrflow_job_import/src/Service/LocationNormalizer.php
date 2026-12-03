<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\hrflow_job_core\Taxonomy\CanonicalTermRegistry;

/**
 * Normalizes provider locations into city / state / country / postal code.
 *
 * Accepts structured objects and strings such as "Bethesda, Maryland",
 * "New York, NY", "US-VA-Arlington", "Toronto, ON" or "London, United Kingdom".
 * States resolve to USPS-style codes; countries to ISO-like keys (us, ca, ...).
 */
final class LocationNormalizer {

  private const REMOTE = ['remote', 'anywhere', 'virtual', 'telework', 'nationwide'];

  public function __construct(private readonly CanonicalTermRegistry $registry) {}

  /**
   * Normalizes a list of locations.
   *
   * @param array $locations
   *   Mixed list of strings and arrays.
   *
   * @return list<array{city: string, state: string, country: string, postal_code: string}>
   *   Unique normalized locations, primary first.
   */
  public function normalizeList(array $locations): array {
    $out = [];
    foreach ($locations as $location) {
      $normalized = is_array($location) ? $this->fromArray($location) : $this->fromString((string) $location);
      if ($normalized === NULL) {
        continue;
      }
      $key = strtolower(implode('|', $normalized));
      $out[$key] = $normalized;
    }
    return array_values($out);
  }

  /**
   * Normalizes a structured location.
   */
  public function fromArray(array $location): ?array {
    $city = trim((string) ($location['city'] ?? $location['locality'] ?? ''));
    $state = trim((string) ($location['state'] ?? $location['region'] ?? $location['admin_area'] ?? ''));
    $country = trim((string) ($location['country'] ?? $location['country_code'] ?? ''));
    $postal = trim((string) ($location['postal_code'] ?? $location['zip'] ?? $location['postal'] ?? ''));
    if ($city === '' && $state === '' && $country === '') {
      return NULL;
    }
    return $this->finish($city, $state, $country, $postal);
  }

  /**
   * Normalizes a location string.
   */
  public function fromString(string $value): ?array {
    $value = trim(strip_tags($value));
    if ($value === '' || in_array(strtolower($value), self::REMOTE, TRUE)) {
      return NULL;
    }
    // Taleo style "US-VA-Arlington".
    if (preg_match('/^([A-Z]{2})-([A-Z]{2})-(.+)$/', $value, $m)) {
      return $this->finish(trim($m[3]), $m[2], $m[1], '');
    }
    $parts = array_values(array_filter(array_map('trim', explode(',', $value)), 'strlen'));
    $city = $parts[0] ?? '';
    $second = $parts[1] ?? '';
    $third = $parts[2] ?? '';
    $country = $third;
    $state = $second;
    // "London, United Kingdom": the second part is a country, not a state.
    if ($third === '' && $second !== '' && $this->registry->resolveKey('countries', $second) !== NULL && $this->registry->resolveKey('states', $second) === NULL) {
      $country = $second;
      $state = '';
    }
    return $this->finish($city, $state, $country, '');
  }

  /**
   * Resolves state and country names to canonical codes.
   */
  private function finish(string $city, string $state, string $country, string $postal): array {
    $stateKey = $state !== '' ? $this->registry->resolveKey('states', $state) : NULL;
    $countryKey = $country !== '' ? $this->registry->resolveKey('countries', $country) : NULL;
    if ($countryKey === NULL && $country !== '') {
      $countryKey = CanonicalTermRegistry::machineKey($country);
    }
    if ($countryKey === NULL && $stateKey !== NULL) {
      // Known codes are US states, except the Canadian provinces listed.
      $countryKey = in_array($stateKey, ['on', 'qc', 'bc', 'ab'], TRUE) ? 'ca' : 'us';
    }
    return [
      'city' => mb_substr(preg_replace('/\s+/', ' ', $city) ?? $city, 0, 128),
      'state' => $stateKey !== NULL ? strtoupper($stateKey) : mb_substr($state, 0, 64),
      'country' => $countryKey ?? '',
      'postal_code' => mb_substr($postal, 0, 16),
    ];
  }

}
