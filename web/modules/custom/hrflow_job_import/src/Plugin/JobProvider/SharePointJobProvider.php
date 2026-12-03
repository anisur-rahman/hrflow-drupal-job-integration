<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Plugin\JobProvider;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\hrflow_job_import\Attribute\JobProvider;
use Drupal\hrflow_job_import\Provider\AbstractHttpJobProvider;
use Drupal\hrflow_job_import\Provider\FetchContext;
use Drupal\hrflow_job_import\Service\ApiResponse;

/**
 * SharePoint Online list via Microsoft Graph (list items with expand=fields).
 *
 * Uses OData $top paging and @odata.nextLink. Column names (Title, JobCode,
 * ...) are list-specific and configurable through field mapping overrides.
 * The live Graph endpoint, tenant and app registration must be supplied and
 * verified by the site owner; local development uses the mock API.
 */
#[JobProvider(
  id: 'sharepoint',
  label: new TranslatableMarkup('SharePoint Online (Microsoft Graph)'),
  description: new TranslatableMarkup('SharePoint list items through Microsoft Graph with OAuth 2.0 client credentials and OData paging.'),
  transport: 'http',
  auth_methods: ['oauth2_client_credentials'],
  source: 'sharepoint',
)]
final class SharePointJobProvider extends AbstractHttpJobProvider {

  /**
   * File pointer.
   */
  protected string $filePointer = '/value';

  /**
   * {@inheritdoc}
   */
  protected function firstPageQuery(FetchContext $context): array {
    return ['$top' => $this->pageSize(50), 'expand' => 'fields'];
  }

  /**
   * {@inheritdoc}
   */
  protected function extractRecords(array $payload): array {
    return $this->requireList($payload['value'] ?? NULL, 'value');
  }

  /**
   * {@inheritdoc}
   */
  protected function nextPage(array $payload, ApiResponse $response, string $url, array $query): ?array {
    $next = $payload['@odata.nextLink'] ?? NULL;
    if (!is_string($next) || $next === '') {
      return NULL;
    }
    $parts = parse_url($next);
    parse_str($parts['query'] ?? '', $nextQuery);
    return [strtok($next, '?'), $nextQuery];
  }

  /**
   * {@inheritdoc}
   */
  public function mapRecord(array $raw): array {
    $f = $raw['fields'] ?? [];
    return [
      'external_id' => $this->value($raw, 'external_id', 'fields.JobCode') ?? ($raw['id'] ?? NULL),
      'requisition_number' => $f['JobCode'] ?? NULL,
      'title' => $this->value($raw, 'title', 'fields.Title'),
      'organization' => $this->value($raw, 'organization', 'fields.Agency'),
      'department' => $f['Department'] ?? NULL,
      'categories' => array_filter([$f['Category'] ?? NULL]),
      'description' => $f['Body'] ?? NULL,
      'skills' => $f['Skills'] ?? '',
      'locations' => [$f['Location'] ?? ''],
      'salary' => ['min' => $f['SalaryMin'] ?? NULL, 'max' => $f['SalaryMax'] ?? NULL, 'currency' => $f['Currency'] ?? NULL, 'period' => $f['SalaryPeriod'] ?? NULL],
      'employment_type' => $f['EmploymentType'] ?? NULL,
      'work_arrangement' => !empty($f['Remote']) ? 'remote' : (!empty($f['Hybrid']) ? 'hybrid' : 'onsite'),
      'security_clearance' => $f['Clearance'] ?? NULL,
      'posted' => $f['PostingDate'] ?? NULL,
      'closing' => $f['ExpiryDate'] ?? NULL,
      'updated' => $raw['lastModifiedDateTime'] ?? NULL,
      'apply_url' => is_array($f['ApplyLink'] ?? NULL) ? ($f['ApplyLink']['Url'] ?? NULL) : ($f['ApplyLink'] ?? NULL),
      'status' => strtolower((string) ($f['Status'] ?? 'open')) === 'open' ? 'open' : 'closed',
    ];
  }

}
