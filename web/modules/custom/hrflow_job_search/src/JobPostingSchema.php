<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_search;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\hrflow_job_core\Enum\JobStatus;
use Drupal\node\NodeInterface;

/**
 * Builds schema.org JobPosting JSON-LD for active jobs.
 *
 * Expired, closed or unpublished jobs return NULL so they are never
 * advertised to search engines as open positions.
 */
final class JobPostingSchema {

  private const EMPLOYMENT = [
    'full_time' => 'FULL_TIME',
    'part_time' => 'PART_TIME',
    'contract' => 'CONTRACTOR',
    'contract_to_hire' => 'CONTRACTOR',
    'temporary' => 'TEMPORARY',
    'internship' => 'INTERN',
  ];
  private const UNIT = ['hour' => 'HOUR', 'day' => 'DAY', 'week' => 'WEEK', 'month' => 'MONTH', 'year' => 'YEAR'];

  public function __construct(private readonly TimeInterface $time) {}

  /**
   * JSON-LD array, or NULL when the job is not active.
   */
  public function build(NodeInterface $node): ?array {
    $status = JobStatus::tryFrom((string) $node->get('field_job_status')->value);
    $closing = $node->get('field_closing_date')->value;
    if (!$node->isPublished() || !$status?->isPublic() || ($closing && strtotime($closing . ' UTC') < $this->time->getRequestTime())) {
      return NULL;
    }
    $key = static fn(NodeInterface $n, string $f) => $n->get($f)->entity?->get('field_canonical_key')->value;
    $label = static fn(NodeInterface $n, string $f) => $n->get($f)->entity?->label();
    $schema = [
      '@context' => 'https://schema.org/',
      '@type' => 'JobPosting',
      'title' => $node->label(),
      'description' => (string) ($node->get('body')->value ?: $node->label()),
      'datePosted' => $node->get('field_posted_date')->value,
      'url' => $node->toUrl('canonical', ['absolute' => TRUE])->toString(),
      'identifier' => ['@type' => 'PropertyValue', 'name' => (string) $label($node, 'field_job_source'), 'value' => (string) $node->get('field_external_id')->value],
      'hiringOrganization' => ['@type' => 'Organization', 'name' => (string) ($label($node, 'field_organization') ?? 'Not specified')],
      'directApply' => FALSE,
    ];
    if ($closing) {
      $schema['validThrough'] = gmdate('c', strtotime($closing . ' UTC'));
    }
    if ($type = self::EMPLOYMENT[$key($node, 'field_employment_type')] ?? NULL) {
      $schema['employmentType'] = $type;
    }
    $locations = [];
    $country = strtoupper((string) $key($node, 'field_country')) ?: NULL;
    if ($city = $node->get('field_city')->value) {
      $locations[] = [
        '@type' => 'Place',
        'address' => array_filter([
          '@type' => 'PostalAddress',
          'addressLocality' => $city,
          'addressRegion' => $label($node, 'field_state'),
          'postalCode' => $node->get('field_zip_code')->value,
          'addressCountry' => $country,
        ]),
      ];
    }
    if ($locations) {
      $schema['jobLocation'] = $locations;
    }
    if ($key($node, 'field_work_arrangement') === 'remote') {
      $schema['jobLocationType'] = 'TELECOMMUTE';
      $schema['applicantLocationRequirements'] = ['@type' => 'Country', 'name' => $country ?? 'US'];
    }
    if (!$node->get('field_salary_min')->isEmpty() || !$node->get('field_salary_max')->isEmpty()) {
      $schema['baseSalary'] = [
        '@type' => 'MonetaryAmount',
        'currency' => $node->get('field_currency')->value ?: 'USD',
        'value' => array_filter([
          '@type' => 'QuantitativeValue',
          'minValue' => $node->get('field_salary_min')->value !== NULL ? (float) $node->get('field_salary_min')->value : NULL,
          'maxValue' => $node->get('field_salary_max')->value !== NULL ? (float) $node->get('field_salary_max')->value : NULL,
          'unitText' => self::UNIT[$node->get('field_salary_period')->value] ?? 'YEAR',
        ], static fn($v) => $v !== NULL),
      ];
    }
    if ($skills = array_map(static fn($t) => $t->label(), $node->get('field_skills')->referencedEntities())) {
      $schema['skills'] = implode(', ', $skills);
    }
    return $schema;
  }

}
