<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\hrflow_job_import\Provider\JobProviderInterface;

/**
 * Turns adapter "mapped records" into the canonical job model.
 *
 * Errors are collected (not thrown) so one bad field produces a complete,
 * reviewable quarantine entry rather than a fatal error.
 */
final class JobNormalizer {

  public function __construct(
    private readonly DateNormalizer $dates,
    private readonly SalaryNormalizer $salaries,
    private readonly LocationNormalizer $locations,
    private readonly HtmlSanitizer $html,
    private readonly JobCategoryClassifier $classifier,
  ) {}

  /**
   * Normalizes one raw provider record.
   *
   * @return array{job: array<string, mixed>, errors: string[]}
   *   Canonical job and errors.
   */
  public function normalize(JobProviderInterface $adapter, array $raw): array {
    $errors = [];
    try {
      $mapped = $adapter->mapRecord($raw);
    }
    catch (\Throwable $e) {
      return ['job' => ['external_id' => '', 'title' => ''], 'errors' => ['Adapter could not map record: ' . $e->getMessage()]];
    }
    $provider = $adapter->getProvider();
    $timezone = $provider->getTimezone();
    $definition = $adapter->getPluginDefinition();
    $source = (string) ($definition['source'] ?? $adapter->getPluginId());

    $skills = $this->list($mapped['skills'] ?? []);
    $title = $this->text($mapped['title'] ?? '');
    $organization = $this->text($mapped['organization'] ?? '') ?: NULL;
    $job = [
      'provider_id' => (string) $provider->id(),
      'source' => $source,
      'external_id' => trim((string) ($mapped['external_id'] ?? '')),
      'requisition_number' => $this->text($mapped['requisition_number'] ?? '') ?: NULL,
      'title' => $title,
      'organization' => $organization,
      'department' => $this->text($mapped['department'] ?? '') ?: NULL,
      'categories' => [],
      'description' => $this->html->sanitize($mapped['description'] ?? NULL, (bool) ($mapped['description_encoded'] ?? FALSE)),
      'responsibilities' => $this->html->listToHtml($mapped['responsibilities'] ?? NULL),
      'required_qualifications' => $this->html->listToHtml($mapped['required_qualifications'] ?? NULL),
      'preferred_qualifications' => $this->html->listToHtml($mapped['preferred_qualifications'] ?? NULL),
      'skills' => $skills,
      'education' => $this->text($mapped['education'] ?? '') ?: NULL,
      'experience_level' => $this->text($mapped['experience_level'] ?? '') ?: NULL,
      'locations' => [],
      'salary' => NULL,
      'employment_type' => $this->text($mapped['employment_type'] ?? '') ?: NULL,
      'work_arrangement' => $this->text($mapped['work_arrangement'] ?? '') ?: NULL,
      'security_clearance' => $this->text($mapped['security_clearance'] ?? '') ?: NULL,
      'posted_date' => NULL,
      'closing_at' => NULL,
      'source_updated_at' => NULL,
      'apply_url' => trim((string) ($mapped['apply_url'] ?? '')),
      'status' => ($mapped['status'] ?? 'open') === 'closed' ? 'closed' : 'open',
      'featured' => (bool) ($mapped['featured'] ?? FALSE),
      'timezone' => $timezone,
    ];
    $job['categories'] = array_slice($this->classifier->classify($this->list($mapped['categories'] ?? []), $title, $skills, (string) $organization, $source), 0, 20);
    $job['locations'] = array_slice($this->locations->normalizeList(is_array($mapped['locations'] ?? NULL) ? $mapped['locations'] : [$mapped['locations'] ?? '']), 0, 50);

    try {
      $job['salary'] = $this->salaries->normalize($mapped['salary'] ?? NULL, (string) ($mapped['default_currency'] ?? 'USD'));
    }
    catch (\InvalidArgumentException $e) {
      $errors[] = 'Salary: ' . $e->getMessage();
    }
    foreach (['posted' => 'posted_date', 'closing' => 'closing_at', 'updated' => 'source_updated_at'] as $from => $to) {
      try {
        $job[$to] = match ($to) {
          'posted_date' => $this->dates->toDate($mapped[$from] ?? NULL, $timezone),
          'closing_at' => $this->dates->toUtc($mapped[$from] ?? NULL, $timezone, TRUE),
          default => $this->dates->toUtc($mapped[$from] ?? NULL, $timezone),
        };
      }
      catch (\InvalidArgumentException $e) {
        $errors[] = ucfirst($from) . ' date: ' . $e->getMessage();
      }
    }
    return ['job' => $job, 'errors' => $errors];
  }

  /**
   * Plain single-line text.
   */
  private function text(mixed $value): string {
    if (!is_scalar($value)) {
      return '';
    }
    return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5)) ?? '');
  }

  /**
   * Normalizes a list given as array or delimited string.
   *
   * @return string[]
   *   Unique, trimmed values.
   */
  private function list(mixed $value): array {
    if (is_string($value)) {
      $value = preg_split('/\s*[;|,]\s*/', $value) ?: [];
    }
    if (!is_array($value)) {
      return [];
    }
    $out = [];
    foreach ($value as $item) {
      if (is_array($item)) {
        $item = $item['name'] ?? $item['value'] ?? '';
      }
      $item = $this->text($item);
      if ($item !== '' && mb_strlen($item) <= 128) {
        $out[mb_strtolower($item)] = $item;
      }
    }
    return array_slice(array_values($out), 0, 50);
  }

}
