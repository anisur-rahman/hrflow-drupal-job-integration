<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Plugin\JobProvider;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\hrflow_job_import\Attribute\JobProvider;
use Drupal\hrflow_job_import\Provider\AbstractHttpJobProvider;
use Drupal\hrflow_job_import\Provider\FetchContext;
use Drupal\hrflow_job_import\Service\ApiResponse;

/**
 * Internal HR recruitment system REST API.
 *
 * Cursor pagination, incremental sync via updated_since, d-m-Y dates,
 * hourly/annual pay in multiple currencies.
 */
#[JobProvider(
  id: 'internal_hr',
  label: new TranslatableMarkup('Internal HR system'),
  description: new TranslatableMarkup('Internal REST API with cursor pagination, OAuth 2.0 and incremental synchronization.'),
  transport: 'http',
  auth_methods: ['oauth2_client_credentials', 'bearer'],
  supports_incremental: TRUE,
  source: 'internal_hr',
)]
final class InternalHrProvider extends AbstractHttpJobProvider {

  /**
   * File pointer.
   */
  protected string $filePointer = '/data/items';

  /**
   * {@inheritdoc}
   */
  protected function firstPageQuery(FetchContext $context): array {
    $query = ['limit' => $this->pageSize(25)];
    if ($context->isIncremental()) {
      $query['updated_since'] = $context->since->format(\DATE_ATOM);
    }
    return $query;
  }

  /**
   * {@inheritdoc}
   */
  protected function extractRecords(array $payload): array {
    return $this->requireList($payload['data']['items'] ?? NULL, 'data.items');
  }

  /**
   * {@inheritdoc}
   */
  protected function nextPage(array $payload, ApiResponse $response, string $url, array $query): ?array {
    $cursor = $payload['paging']['next_cursor'] ?? NULL;
    return is_string($cursor) && $cursor !== '' ? [$url, ['cursor' => $cursor] + $query] : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function mapRecord(array $raw): array {
    $place = $raw['place'] ?? [];
    $pay = $raw['pay'] ?? NULL;
    $policy = (string) ($raw['remote_policy'] ?? '');
    return [
      'external_id' => $this->value($raw, 'external_id', 'ref'),
      'requisition_number' => $raw['ref'] ?? NULL,
      'title' => static::path($raw, 'position.title'),
      'organization' => static::path($raw, 'org.name'),
      'department' => static::path($raw, 'org.division'),
      'categories' => array_filter([static::path($raw, 'position.category')]),
      'description' => static::path($raw, 'text.summary'),
      'responsibilities' => static::path($raw, 'text.duties'),
      'required_qualifications' => static::path($raw, 'text.must_have'),
      'preferred_qualifications' => static::path($raw, 'text.nice_to_have'),
      'education' => static::path($raw, 'text.education'),
      'experience_level' => static::path($raw, 'position.level'),
      'skills' => array_map(static fn($s) => preg_replace('/\s+experience$/i', '', (string) $s), static::path($raw, 'text.must_have') ?? []),
      'locations' => [['city' => $place['city'] ?? '', 'state' => $place['region'] ?? '', 'country' => $place['country_code'] ?? '', 'postal_code' => $place['postal'] ?? '']],
      'salary' => is_array($pay) ? ['min' => $pay['amount_from'] ?? NULL, 'max' => $pay['amount_to'] ?? NULL, 'currency' => $pay['ccy'] ?? NULL, 'period' => $pay['unit'] ?? NULL] : NULL,
      'employment_type' => $raw['employment'] ?? NULL,
      'work_arrangement' => match (TRUE) {
        str_starts_with($policy, 'REMOTE') => 'remote',
        str_starts_with($policy, 'HYBRID') => 'hybrid',
        $policy === 'OFFICE' => 'onsite',
        default => $policy,
      },
      'security_clearance' => $raw['clearance'] ?? NULL,
      'posted' => static::path($raw, 'dates.opened'),
      'closing' => static::path($raw, 'dates.closes'),
      'updated' => $raw['modified'] ?? NULL,
      'apply_url' => $raw['link'] ?? NULL,
      'status' => ($raw['state'] ?? 'ACTIVE') === 'ACTIVE' ? 'open' : 'closed',
      'featured' => static::bool($raw['featured'] ?? FALSE),
    ];
  }

}
