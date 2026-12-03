<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Plugin\JobProvider;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\hrflow_job_import\Attribute\JobProvider;
use Drupal\hrflow_job_import\Provider\AbstractHttpJobProvider;
use Drupal\hrflow_job_import\Provider\FetchContext;
use Drupal\hrflow_job_import\Service\ApiResponse;

/**
 * Greenhouse-style job board (HRFlow fixture contract).
 *
 * The "content" field is HTML-escaped HTML; salary, workplace type and
 * deadlines arrive as metadata name/value pairs; pagination follows the
 * Link rel="next" header.
 */
#[JobProvider(
  id: 'greenhouse',
  label: new TranslatableMarkup('Greenhouse'),
  description: new TranslatableMarkup('Greenhouse-style job board with Link-header pagination and escaped HTML content (simulated contract).'),
  transport: 'http',
  auth_methods: ['none', 'basic'],
  source: 'greenhouse',
)]
final class GreenhouseProvider extends AbstractHttpJobProvider {

  /**
   * File pointer.
   */
  protected string $filePointer = '/jobs';

  /**
   * {@inheritdoc}
   */
  protected function firstPageQuery(FetchContext $context): array {
    return ['page' => 1, 'per_page' => $this->pageSize(50)];
  }

  /**
   * {@inheritdoc}
   */
  protected function extractRecords(array $payload): array {
    return $this->requireList($payload['jobs'] ?? NULL, 'jobs');
  }

  /**
   * {@inheritdoc}
   */
  protected function nextPage(array $payload, ApiResponse $response, string $url, array $query): ?array {
    $link = $response->header('link') ?? '';
    if (preg_match('/<([^>]+)>;\s*rel="next"/', $link, $m)) {
      $parts = parse_url($m[1]);
      parse_str($parts['query'] ?? '', $next);
      $base = strtok($m[1], '?');
      return [$base, $next];
    }
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function mapRecord(array $raw): array {
    $meta = [];
    foreach ($raw['metadata'] ?? [] as $item) {
      if (isset($item['name'])) {
        $meta[strtolower((string) $item['name'])] = $item['value'] ?? NULL;
      }
    }
    $locations = [];
    foreach ($raw['offices'] ?? [] as $office) {
      $locations[] = (string) ($office['location'] ?? '');
    }
    if (!$locations) {
      $locations[] = (string) static::path($raw, 'location.name');
    }
    return [
      'external_id' => (string) $this->value($raw, 'external_id', 'id'),
      'requisition_number' => $raw['requisition_id'] ?? NULL,
      'title' => $this->value($raw, 'title', 'title'),
      'organization' => $raw['company_name'] ?? NULL,
      'department' => static::path($raw, 'departments.0.name'),
      'description' => $raw['content'] ?? NULL,
      'description_encoded' => TRUE,
      'skills' => is_array($meta['skills'] ?? NULL) ? $meta['skills'] : [],
      'experience_level' => $meta['experience level'] ?? NULL,
      'locations' => $locations,
      'salary' => isset($meta['salary range']) ? (string) $meta['salary range'] : NULL,
      'employment_type' => $meta['employment type'] ?? NULL,
      'work_arrangement' => $meta['workplace type'] ?? NULL,
      'posted' => $raw['first_published'] ?? NULL,
      'closing' => $meta['application deadline'] ?? NULL,
      'updated' => $raw['updated_at'] ?? NULL,
      'apply_url' => $raw['absolute_url'] ?? NULL,
      'status' => 'open',
    ];
  }

}
