<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Plugin\JobProvider;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\hrflow_job_import\Attribute\JobProvider;
use Drupal\hrflow_job_import\Provider\AbstractHttpJobProvider;
use Drupal\hrflow_job_import\Provider\FetchContext;
use Drupal\hrflow_job_import\Service\ApiResponse;

/**
 * Lever-style postings (HRFlow fixture contract).
 *
 * Epoch-millisecond timestamps, workplaceType, list sections and
 * salaryRange intervals ("per-hour-wage", "per-year-salary").
 */
#[JobProvider(
  id: 'lever',
  label: new TranslatableMarkup('Lever'),
  description: new TranslatableMarkup('Lever-style postings with skip/limit pagination (simulated contract).'),
  transport: 'http',
  auth_methods: ['none', 'api_key'],
  source: 'lever',
)]
final class LeverProvider extends AbstractHttpJobProvider {

  /**
   * File pointer.
   */
  protected string $filePointer = '/data';

  /**
   * {@inheritdoc}
   */
  protected function firstPageQuery(FetchContext $context): array {
    return ['skip' => 0, 'limit' => $this->pageSize(100)];
  }

  /**
   * {@inheritdoc}
   */
  protected function extractRecords(array $payload): array {
    return $this->requireList(array_is_list($payload) ? $payload : ($payload['data'] ?? NULL), 'data');
  }

  /**
   * {@inheritdoc}
   */
  protected function nextPage(array $payload, ApiResponse $response, string $url, array $query): ?array {
    if (!empty($payload['hasNext']) && isset($payload['next']) && ctype_digit((string) $payload['next'])) {
      return [$url, ['skip' => (int) $payload['next']] + $query];
    }
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function mapRecord(array $raw): array {
    $sections = [];
    foreach ($raw['lists'] ?? [] as $list) {
      $sections[strtolower((string) ($list['text'] ?? ''))] = '<ul>' . ($list['content'] ?? '') . '</ul>';
    }
    $country = strtoupper((string) ($raw['country'] ?? ''));
    $locations = [];
    foreach (static::path($raw, 'categories.allLocations') ?? [static::path($raw, 'categories.location')] as $location) {
      $parts = array_map('trim', explode(',', (string) $location));
      $locations[] = [
        'city' => $parts[0] ?? '',
        // "Berlin, DE": the second part is a country unless the job is in the US/Canada.
        'state' => in_array($country, ['US', 'CA'], TRUE) ? ($parts[1] ?? '') : '',
        'country' => $country,
      ];
    }
    $salary = $raw['salaryRange'] ?? NULL;
    return [
      'external_id' => $this->value($raw, 'external_id', 'id'),
      'title' => $this->value($raw, 'title', 'text'),
      'organization' => $raw['company'] ?? NULL,
      'department' => static::path($raw, 'categories.team'),
      'categories' => array_filter([static::path($raw, 'categories.department')]),
      'description' => ($raw['description'] ?? '') . ($raw['additional'] ?? ''),
      'responsibilities' => $sections['responsibilities'] ?? NULL,
      'required_qualifications' => $sections['requirements'] ?? NULL,
      'skills' => $raw['tags'] ?? [],
      'experience_level' => static::path($raw, 'categories.level'),
      'locations' => $locations,
      'salary' => is_array($salary) ? ['min' => $salary['min'] ?? NULL, 'max' => $salary['max'] ?? NULL, 'currency' => $salary['currency'] ?? NULL, 'period' => $salary['interval'] ?? NULL] : NULL,
      'employment_type' => static::path($raw, 'categories.commitment'),
      'work_arrangement' => $raw['workplaceType'] ?? NULL,
      'posted' => $raw['createdAt'] ?? NULL,
      'updated' => $raw['updatedAt'] ?? NULL,
      'apply_url' => $raw['applyUrl'] ?? $raw['hostedUrl'] ?? NULL,
      'status' => 'open',
    ];
  }

}
