<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_api;

use Drupal\Core\Render\RendererInterface;
use Drupal\node\NodeInterface;

/**
 * Public JSON representation of a job.
 *
 * An explicit allowlist of public fields: provider identity, checksums,
 * sync metadata and normalized salary internals are never exposed.
 */
final class JobSerializer {

  public function __construct(private readonly RendererInterface $renderer) {}

  /**
   * Summary representation.
   */
  public function summary(NodeInterface $node): array {
    $term = fn(string $f) => $node->get($f)->entity?->label();
    $apply = $node->get('field_apply_url')->isEmpty() ? NULL : $node->get('field_apply_url')->first()->getUrl()->toString();
    return [
      'id' => (int) $node->id(),
      'title' => $node->label(),
      'url' => $node->toUrl('canonical', ['absolute' => TRUE])->toString(),
      'external_id' => $node->get('field_external_id')->value,
      'source' => $term('field_job_source'),
      'organization' => $term('field_organization'),
      'department' => $term('field_department'),
      'location' => [
        'city' => $node->get('field_city')->value,
        'state' => $term('field_state'),
        'country' => $term('field_country'),
        'all' => array_column($node->get('field_locations')->getValue(), 'value'),
      ],
      'work_arrangement' => $term('field_work_arrangement'),
      'employment_type' => $term('field_employment_type'),
      'security_clearance' => $term('field_security_clearance'),
      'salary' => $node->get('field_salary_min')->isEmpty() && $node->get('field_salary_max')->isEmpty() ? NULL : [
        'min' => $node->get('field_salary_min')->value !== NULL ? (float) $node->get('field_salary_min')->value : NULL,
        'max' => $node->get('field_salary_max')->value !== NULL ? (float) $node->get('field_salary_max')->value : NULL,
        'currency' => $node->get('field_currency')->value,
        'period' => $node->get('field_salary_period')->value,
      ],
      'posted_date' => $node->get('field_posted_date')->value,
      'closing_at' => $node->get('field_closing_date')->value ? $node->get('field_closing_date')->value . 'Z' : NULL,
      'featured' => (bool) $node->get('field_featured')->value,
      'apply_url' => $apply,
    ];
  }

  /**
   * Full representation.
   */
  public function full(NodeInterface $node): array {
    $labels = fn(string $f) => array_map(static fn($e) => $e->label(), $node->get($f)->referencedEntities());
    $text = function (string $f) use ($node): ?string {
      if ($node->get($f)->isEmpty()) {
        return NULL;
      }
      $build = ['#type' => 'processed_text', '#text' => $node->get($f)->value, '#format' => 'job_restricted_html'];
      return (string) $this->renderer->renderInIsolation($build);
    };
    return $this->summary($node) + [
      'categories' => $labels('field_job_category'),
      'skills' => $labels('field_skills'),
      'experience_level' => $node->get('field_experience_level')->entity?->label(),
      'education' => $node->get('field_education')->value,
      'description_html' => $text('body'),
      'responsibilities_html' => $text('field_responsibilities'),
      'required_qualifications_html' => $text('field_required_qualifications'),
      'preferred_qualifications_html' => $text('field_preferred_qualifications'),
      'status' => $node->get('field_job_status')->value,
      'updated' => gmdate('c', (int) $node->getChangedTime()),
    ];
  }

}
