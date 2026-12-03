<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Plugin\JobProvider;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\hrflow_job_import\Attribute\JobProvider;
use Drupal\hrflow_job_import\Provider\AbstractHttpJobProvider;
use Drupal\hrflow_job_import\Provider\FetchContext;
use Drupal\hrflow_job_import\Service\ApiResponse;

/**
 * Workday-style job postings (HRFlow fixture contract).
 *
 * ExternalPath is relative and resolved against the feed's careerSiteUrl;
 * deadlines use m/d/Y. Real Workday tenants expose tenant-specific,
 * authorized APIs or RaaS reports; map them only after verifying the contract.
 */
#[JobProvider(
  id: 'workday',
  label: new TranslatableMarkup('Workday'),
  description: new TranslatableMarkup('Workday-style postings with offset/limit pagination and OAuth 2.0 client credentials (simulated contract).'),
  transport: 'http',
  auth_methods: ['oauth2_client_credentials', 'bearer'],
  source: 'workday',
)]
final class WorkdayProvider extends AbstractHttpJobProvider {

  /**
   * File pointer.
   */
  protected string $filePointer = '/jobPostings';

  /**
   * Career site base URL from the current page.
   */
  protected string $careerSiteUrl = '';

  /**
   * {@inheritdoc}
   */
  protected function firstPageQuery(FetchContext $context): array {
    return ['offset' => 0, 'limit' => $this->pageSize(20)];
  }

  /**
   * {@inheritdoc}
   */
  protected function extractRecords(array $payload): array {
    return $this->requireList($payload['jobPostings'] ?? NULL, 'jobPostings');
  }

  /**
   * {@inheritdoc}
   */
  protected function onPage(array $payload): void {
    $this->careerSiteUrl = rtrim((string) ($payload['careerSiteUrl'] ?? ''), '/');
  }

  /**
   * {@inheritdoc}
   */
  public function readFile(string $path): \Generator {
    $this->careerSiteUrl = rtrim((string) $this->fileReader->value($path, '/careerSiteUrl'), '/');
    yield from parent::readFile($path);
  }

  /**
   * {@inheritdoc}
   */
  protected function nextPage(array $payload, ApiResponse $response, string $url, array $query): ?array {
    $next = (int) $query['offset'] + (int) $query['limit'];
    return $next < (int) ($payload['total'] ?? 0) ? [$url, ['offset' => $next] + $query] : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function mapRecord(array $raw): array {
    $path = (string) ($raw['externalPath'] ?? '');
    $apply = preg_match('#^https?://#', $path) ? $path : ($this->careerSiteUrl !== '' ? $this->careerSiteUrl . '/' . ltrim($path, '/') : $path);
    $comp = is_array($raw['compensation'] ?? NULL) ? $raw['compensation'] : NULL;
    $remote = (string) ($raw['remoteType'] ?? '');
    return [
      'external_id' => $this->value($raw, 'external_id', 'requisitionId'),
      'requisition_number' => $raw['requisitionId'] ?? NULL,
      'title' => $this->value($raw, 'title', 'jobTitle'),
      'organization' => $this->value($raw, 'organization', 'companyName'),
      'department' => $this->value($raw, 'department', 'jobFamily'),
      'categories' => array_filter([$raw['jobFamilyGroup'] ?? NULL]),
      'description' => $raw['jobDescription'] ?? NULL,
      'skills' => $raw['skills'] ?? [],
      'experience_level' => $raw['managementLevel'] ?? NULL,
      'locations' => array_merge([$raw['locationName'] ?? ''], $raw['additionalLocations'] ?? []),
      'salary' => $comp ? ['min' => $comp['min'] ?? NULL, 'max' => $comp['max'] ?? NULL, 'currency' => $comp['currency'] ?? NULL, 'period' => $comp['frequency'] ?? NULL] : NULL,
      'employment_type' => $raw['timeType'] ?? NULL,
      'work_arrangement' => $remote,
      'posted' => $raw['datePosted'] ?? NULL,
      'closing' => $raw['applicationDeadline'] ?? NULL,
      'updated' => $raw['lastUpdated'] ?? NULL,
      'apply_url' => $apply,
      'status' => strtolower((string) ($raw['postingStatus'] ?? 'open')) === 'open' ? 'open' : 'closed',
    ];
  }

}
