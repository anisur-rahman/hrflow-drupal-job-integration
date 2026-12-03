<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Plugin\JobProvider;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\hrflow_job_import\Attribute\JobProvider;
use Drupal\hrflow_job_import\Provider\AbstractHttpJobProvider;
use Drupal\hrflow_job_import\Provider\FetchContext;
use Drupal\hrflow_job_import\Service\ApiResponse;

/**
 * Oracle Taleo-style requisition export (HRFlow fixture contract).
 *
 * Locations like "US-VA-Arlington", formatted salary strings, ISO dates with
 * offsets and Posted/Unposted statuses. Real Taleo integrations depend on
 * the customer's licensed APIs or exports and must be verified per tenant.
 */
#[JobProvider(
  id: 'taleo',
  label: new TranslatableMarkup('Oracle Taleo'),
  description: new TranslatableMarkup('Taleo-style requisitions with start/pageSize pagination and HTTP Basic authentication (simulated contract).'),
  transport: 'http',
  auth_methods: ['basic', 'oauth2_client_credentials'],
  source: 'taleo',
)]
final class TaleoProvider extends AbstractHttpJobProvider {

  /**
   * File pointer.
   */
  protected string $filePointer = '/requisitionList/requisition';

  /**
   * {@inheritdoc}
   */
  protected function firstPageQuery(FetchContext $context): array {
    return ['start' => 1, 'pageSize' => $this->pageSize(25)];
  }

  /**
   * {@inheritdoc}
   */
  protected function extractRecords(array $payload): array {
    return $this->requireList($payload['requisitionList']['requisition'] ?? NULL, 'requisitionList.requisition');
  }

  /**
   * {@inheritdoc}
   */
  protected function nextPage(array $payload, ApiResponse $response, string $url, array $query): ?array {
    $next = (int) $query['start'] + (int) $query['pageSize'];
    return $next <= (int) ($payload['requisitionList']['totalCount'] ?? 0) ? [$url, ['start' => $next] + $query] : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function mapRecord(array $raw): array {
    return [
      'external_id' => $this->value($raw, 'external_id', 'contestNumber'),
      'requisition_number' => $raw['contestNumber'] ?? NULL,
      'title' => $this->value($raw, 'title', 'title'),
      'organization' => static::path($raw, 'organization.name'),
      'department' => $raw['department'] ?? NULL,
      'categories' => array_filter([static::path($raw, 'jobField.name')]),
      'description' => $raw['description'] ?? NULL,
      'required_qualifications' => $raw['qualifications'] ?? NULL,
      'skills' => array_map('trim', explode('|', strip_tags(str_replace('</li><li>', '|', (string) ($raw['qualifications'] ?? ''))))),
      'locations' => array_merge([$raw['primaryLocation'] ?? ''], $raw['otherLocations'] ?? []),
      'salary' => ['min' => $raw['minSalary'] ?? NULL, 'max' => $raw['maxSalary'] ?? NULL, 'currency' => $raw['currency'] ?? NULL, 'period' => $raw['salaryBasis'] ?? NULL],
      'employment_type' => $raw['jobSchedule'] ?? NULL,
      'work_arrangement' => $raw['workplace'] ?? NULL,
      'security_clearance' => $raw['clearance'] ?? NULL,
      'posted' => $raw['openDate'] ?? NULL,
      'closing' => $raw['unpostingDate'] ?? NULL,
      'updated' => $raw['openDate'] ?? NULL,
      'apply_url' => $raw['url'] ?? NULL,
      'status' => strtolower((string) ($raw['status'] ?? '')) === 'posted' ? 'open' : 'closed',
    ];
  }

}
