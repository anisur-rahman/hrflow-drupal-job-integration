<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Plugin\JobProvider;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\hrflow_job_import\Attribute\JobProvider;
use Drupal\hrflow_job_import\Exception\ProviderException;
use Drupal\hrflow_job_import\Provider\AbstractJobProvider;
use Drupal\hrflow_job_import\Provider\ConnectionTestResult;
use Drupal\hrflow_job_import\Provider\FetchContext;

/**
 * Legacy recruitment system CSV export, transformed row by row into JSON.
 *
 * The export is streamed to a private temporary file and read with
 * SplFileObject, so memory use does not grow with file size.
 */
#[JobProvider(
  id: 'csv',
  label: new TranslatableMarkup('Legacy CSV export'),
  description: new TranslatableMarkup('Nightly CSV export (HTTP download or private file) converted to JSON records.'),
  transport: 'http',
  auth_methods: ['none', 'api_key', 'basic'],
  source: 'legacy_csv',
  file_format: 'csv',
)]
final class CsvJobProvider extends AbstractJobProvider {

  /**
   * {@inheritdoc}
   */
  public function fetch(FetchContext $context): \Generator {
    $location = $this->getProvider()->getFileLocation();
    if ($this->getProvider()->getBaseUrl() === '' && str_starts_with($location, 'private://')) {
      $path = (string) $this->fileSystem->realpath($location);
      $temporary = FALSE;
    }
    else {
      $path = $this->tempFile('csv');
      $temporary = TRUE;
      $response = $this->apiClient->download($this->getProvider(), $this->endpointUrl(), $path, $context, $context->conditional, 'text/csv');
      if ($response->notModified) {
        $context->notes[] = 'CSV export unchanged (HTTP 304).';
        return;
      }
    }
    if (!is_readable($path)) {
      throw new ProviderException('CSV export is not readable.');
    }
    try {
      yield from $this->readFile($path);
      $context->pages = 1;
      $context->complete = TRUE;
    }
    finally {
      if ($temporary) {
        @unlink($path);
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function readFile(string $path): \Generator {
    yield from $this->fileReader->iterateCsv($path);
  }

  /**
   * {@inheritdoc}
   */
  public function testConnection(): ConnectionTestResult {
    $context = new FetchContext('full', NULL, TRUE, 1);
    try {
      $count = 0;
      foreach ($this->fetch($context) as $row) {
        $count++;
      }
      return new ConnectionTestResult(TRUE, sprintf('CSV export readable; %d row(s).', $count), $context->httpStatus, $context->averageResponseTime(), $count);
    }
    catch (ProviderException $e) {
      return new ConnectionTestResult(FALSE, $e->getMessage(), $e->httpStatus);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function mapRecord(array $raw): array {
    return [
      'external_id' => $this->value($raw, 'external_id', 'JOB_NO'),
      'requisition_number' => $raw['JOB_NO'] ?? NULL,
      'title' => $this->value($raw, 'title', 'JOB_TITLE'),
      'organization' => $raw['ORG'] ?? NULL,
      'department' => $raw['DEPT'] ?? NULL,
      'description' => isset($raw['DESCRIPTION']) ? '<p>' . htmlspecialchars($raw['DESCRIPTION'], ENT_QUOTES) . '</p>' : NULL,
      'skills' => $raw['SKILLS'] ?? '',
      'locations' => [['city' => $raw['CITY'] ?? '', 'state' => $raw['STATE'] ?? '', 'country' => 'US', 'postal_code' => $raw['ZIP'] ?? '']],
      'salary' => ['min' => $raw['SAL_LOW'] ?? NULL, 'max' => $raw['SAL_HIGH'] ?? NULL, 'currency' => 'USD', 'period' => $raw['SAL_UNIT'] ?? NULL],
      'employment_type' => $raw['TYPE'] ?? NULL,
      'work_arrangement' => $raw['WORK_MODE'] ?? NULL,
      'posted' => $raw['POSTED'] ?? NULL,
      'closing' => $raw['CLOSES'] ?? NULL,
      'apply_url' => $raw['URL'] ?? NULL,
      'status' => ($raw['STATUS'] ?? 'A') === 'A' ? 'open' : 'closed',
    ];
  }

}
