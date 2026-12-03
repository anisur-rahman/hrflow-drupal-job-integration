<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\Core\Extension\ModuleExtensionList;
use JsonSchema\Constraints\Constraint;
use JsonSchema\Validator;

/**
 * Validates canonical job records.
 *
 * Structure is checked against schema/canonical-job.schema.json (JSON
 * Schema draft-07); business rules (URL policy, date order, salary sanity)
 * are checked in PHP.
 */
final class JobValidator {

  /**
   * Schema.
   */
  private ?object $schema = NULL;

  public function __construct(
    private readonly ModuleExtensionList $moduleList,
    private readonly UrlPolicy $urlPolicy,
  ) {}

  /**
   * Validates a canonical record.
   *
   * @param array $job
   *   Canonical job.
   * @param string[] $allowedApplyDomains
   *   Provider-specific application domain allowlist.
   *
   * @return string[]
   *   Errors; empty when valid.
   */
  public function validate(array $job, array $allowedApplyDomains = []): array {
    $errors = [];
    if (trim((string) ($job['external_id'] ?? '')) === '') {
      $errors[] = 'External job ID is required.';
    }
    if (trim((string) ($job['title'] ?? '')) === '') {
      $errors[] = 'Job title is required.';
    }
    $validator = new Validator();
    $data = json_decode(json_encode($job, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
    $validator->validate($data, $this->schema(), Constraint::CHECK_MODE_NORMAL);
    foreach ($validator->getErrors() as $error) {
      $property = $error['property'] !== '' ? $error['property'] : 'record';
      $errors[] = sprintf('%s: %s', $property, $error['message']);
    }
    if (!empty($job['apply_url']) && is_string($job['apply_url'])) {
      if ($message = $this->urlPolicy->applyUrlError($job['apply_url'], $allowedApplyDomains)) {
        $errors[] = 'apply_url: ' . $message;
      }
    }
    elseif (empty($job['apply_url'])) {
      $errors[] = 'apply_url: An application URL is required.';
    }
    if (!empty($job['posted_date']) && !empty($job['closing_at']) && substr($job['closing_at'], 0, 10) < $job['posted_date']) {
      $errors[] = 'closing_at: Closing date is before the posted date.';
    }
    if (!empty($job['salary']) && $job['salary']['min'] > $job['salary']['max']) {
      $errors[] = 'salary: Minimum exceeds maximum.';
    }
    return array_values(array_unique($errors));
  }

  /**
   * Loads the JSON Schema once.
   */
  private function schema(): object {
    if ($this->schema === NULL) {
      $path = $this->moduleList->getPath('hrflow_job_import') . '/schema/canonical-job.schema.json';
      $this->schema = json_decode((string) file_get_contents($path), FALSE, 64, JSON_THROW_ON_ERROR);
    }
    return $this->schema;
  }

}
