<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Plugin\JobProvider;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\hrflow_job_import\Attribute\JobProvider;
use Drupal\hrflow_job_import\Provider\AbstractHttpJobProvider;
use Drupal\hrflow_job_import\Provider\FetchContext;
use Drupal\hrflow_job_import\Service\ApiResponse;

/**
 * USAJOBS-style federal feed (HRFlow fixture contract).
 *
 * Written against data/usajobs.json. The official USAJOBS Search API uses a
 * different, documented response structure and its own authentication
 * headers; a live integration needs a separately verified mapping.
 */
#[JobProvider(
  id: 'usajobs',
  label: new TranslatableMarkup('USAJOBS'),
  description: new TranslatableMarkup('Federal jobs feed with page/per_page pagination and API key authentication (simulated contract).'),
  transport: 'http',
  auth_methods: ['api_key', 'none'],
  supports_incremental: TRUE,
  source: 'usajobs',
)]
final class UsaJobsProvider extends AbstractHttpJobProvider {

  /**
   * File pointer.
   */
  protected string $filePointer = '/jobs';

  /**
   * {@inheritdoc}
   */
  protected function firstPageQuery(FetchContext $context): array {
    $query = ['page' => 1, 'per_page' => $this->pageSize(25)];
    if ($context->isIncremental()) {
      $query['updated_since'] = $context->since->format(\DATE_ATOM);
    }
    return $query;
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
    $page = (int) ($payload['page'] ?? $query['page']);
    $pages = (int) ($payload['total_pages'] ?? 1);
    return $page < $pages ? [$url, ['page' => $page + 1] + $query] : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function mapRecord(array $raw): array {
    $locations = [];
    if (is_array($raw['location'] ?? NULL)) {
      $locations[] = $raw['location'];
    }
    foreach ($raw['additional_locations'] ?? [] as $extra) {
      $locations[] = $extra;
    }
    $salary = $raw['salary'] ?? NULL;
    return [
      'external_id' => $this->value($raw, 'external_id', 'job_id'),
      'title' => $this->value($raw, 'title', 'title'),
      'organization' => $this->value($raw, 'organization', 'agency'),
      'department' => $this->value($raw, 'department', 'department'),
      'categories' => array_filter([$raw['job_category'] ?? NULL]),
      'description' => $this->value($raw, 'description', 'description'),
      'responsibilities' => $raw['responsibilities'] ?? NULL,
      'required_qualifications' => static::path($raw, 'qualifications.required'),
      'preferred_qualifications' => static::path($raw, 'qualifications.preferred'),
      'education' => static::path($raw, 'qualifications.education'),
      'experience_level' => $raw['experience_level'] ?? NULL,
      'skills' => $raw['skills'] ?? [],
      'locations' => $locations,
      'salary' => is_array($salary) ? ['min' => $salary['minimum'] ?? NULL, 'max' => $salary['maximum'] ?? NULL, 'currency' => $salary['currency'] ?? NULL, 'period' => $salary['period'] ?? NULL] : NULL,
      'employment_type' => $raw['employment_type'] ?? NULL,
      'work_arrangement' => $raw['work_arrangement'] ?? NULL,
      'security_clearance' => $raw['security_clearance'] ?? NULL,
      'posted' => $raw['posted_date'] ?? NULL,
      'closing' => $raw['closing_date'] ?? NULL,
      'updated' => $raw['updated_at'] ?? NULL,
      'apply_url' => $this->value($raw, 'apply_url', 'apply_url'),
      'status' => in_array(strtolower((string) ($raw['status'] ?? 'open')), ['closed', 'cancelled', 'filled'], TRUE) ? 'closed' : 'open',
      'featured' => static::bool($raw['featured'] ?? FALSE),
    ];
  }

}
