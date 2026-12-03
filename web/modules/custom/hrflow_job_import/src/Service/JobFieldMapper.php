<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\node\NodeInterface;

/**
 * Writes canonical job data onto Job Listing node fields.
 */
final class JobFieldMapper {

  public const TEXT_FORMAT = 'job_restricted_html';

  public function __construct(private readonly TaxonomyResolver $taxonomy) {}

  /**
   * Applies business fields to a node (does not save it).
   */
  public function apply(NodeInterface $node, array $job): void {
    $node->setTitle(mb_substr($job['title'], 0, 255));
    $node->set('field_external_id', $job['external_id']);
    $node->set('field_provider_id', $job['provider_id']);
    $node->set('field_job_source', $this->taxonomy->resolve('job_sources', $job['source']));
    $node->set('field_organization', $this->taxonomy->resolve('organizations', $job['organization']));
    $node->set('field_department', $this->taxonomy->resolve('departments', $job['department']));
    $node->set('field_job_category', $this->taxonomy->resolveMultiple('job_categories', $job['categories']));
    $node->set('field_skills', $this->taxonomy->resolveMultiple('technical_skills', $job['skills']));
    $node->set('field_experience_level', $this->taxonomy->resolve('experience_levels', $job['experience_level']));
    $node->set('field_employment_type', $this->taxonomy->resolve('employment_types', $job['employment_type']));
    $node->set('field_work_arrangement', $this->taxonomy->resolve('work_arrangements', $job['work_arrangement']));
    $node->set('field_security_clearance', $this->taxonomy->resolve('security_clearances', $job['security_clearance']));
    $node->set('field_education', $job['education']);

    foreach (['body' => 'description', 'field_responsibilities' => 'responsibilities', 'field_required_qualifications' => 'required_qualifications', 'field_preferred_qualifications' => 'preferred_qualifications'] as $field => $key) {
      $node->set($field, $job[$key] !== '' ? ['value' => $job[$key], 'format' => self::TEXT_FORMAT] : NULL);
    }

    $primary = $job['locations'][0] ?? NULL;
    $node->set('field_city', $primary['city'] ?? NULL);
    $node->set('field_state', $primary && $primary['state'] !== '' ? $this->taxonomy->resolve('states', $primary['state']) : NULL);
    $node->set('field_country', $primary && $primary['country'] !== '' ? $this->taxonomy->resolve('countries', $primary['country']) : NULL);
    $node->set('field_zip_code', $primary['postal_code'] ?? NULL ?: NULL);
    $node->set('field_locations', array_map([$this, 'formatLocation'], $job['locations']));

    $salary = $job['salary'];
    $node->set('field_salary_min', $salary['min'] ?? NULL);
    $node->set('field_salary_max', $salary['max'] ?? NULL);
    $node->set('field_currency', $salary['currency'] ?? NULL);
    $node->set('field_salary_period', $salary['period'] ?? NULL);
    $node->set('field_salary_annual_min', $salary['annual_min_usd'] ?? NULL);
    $node->set('field_salary_annual_max', $salary['annual_max_usd'] ?? NULL);

    $node->set('field_posted_date', $job['posted_date']);
    $node->set('field_closing_date', $job['closing_at']);
    $node->set('field_source_updated', $job['source_updated_at']);
    $node->set('field_apply_url', ['uri' => $job['apply_url'], 'title' => '', 'options' => []]);
    if (!empty($job['featured'])) {
      // Providers can feature a job; editors may also feature jobs manually,
      // so an absent provider flag never removes an editor's choice.
      $node->set('field_featured', TRUE);
    }
  }

  /**
   * Builds a "City, ST, Country" display string.
   */
  public function formatLocation(array $location): string {
    $country = strtoupper($location['country'] ?? '');
    return implode(', ', array_filter([$location['city'] ?? '', $location['state'] ?? '', $country === 'US' ? '' : $country]));
  }

}
