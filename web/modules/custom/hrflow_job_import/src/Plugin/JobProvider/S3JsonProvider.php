<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Plugin\JobProvider;

use Aws\Exception\AwsException;
use Aws\S3\S3Client;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\hrflow_job_import\Attribute\JobProvider;
use Drupal\hrflow_job_import\Exception\ProviderException;
use Drupal\hrflow_job_import\Provider\AbstractJobProvider;
use Drupal\hrflow_job_import\Provider\ConnectionTestResult;
use Drupal\hrflow_job_import\Provider\FetchContext;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Scheduled JSON export stored in Amazon S3.
 *
 * Credentials come from the AWS SDK default provider chain (IRSA / task
 * role in AWS, environment variables locally); nothing is stored in Drupal
 * configuration. file_location is s3://bucket, endpoint is the object key.
 * A base_url, when set, overrides the S3 endpoint (path-style), which is how
 * the local mock API emulates S3. Objects are streamed to a private
 * temporary file and parsed incrementally; ETags enable conditional GETs.
 */
#[JobProvider(
  id: 's3_json',
  label: new TranslatableMarkup('AWS S3 JSON file'),
  description: new TranslatableMarkup('JSON export object in Amazon S3 (IAM role / default credential chain).'),
  transport: 's3',
  auth_methods: ['aws'],
  source: 's3_export',
)]
final class S3JsonProvider extends AbstractJobProvider {

  private const ETAG_STATE = 'hrflow_job_import.s3_etags';

  /**
   * File pointer.
   */
  protected string $filePointer = '/Records';

  /**
   * State API (object ETags for conditional GETs).
   */
  protected StateInterface $state;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->state = $container->get('state');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function fetch(FetchContext $context): \Generator {
    [$bucket, $key] = $this->location();
    $etags = $this->state->get(self::ETAG_STATE, []);
    $target = $this->tempFile('json');
    $started = hrtime(TRUE);
    try {
      $result = $this->client()->getObject(array_filter([
        'Bucket' => $bucket,
        'Key' => $key,
        'SaveAs' => $target,
        'IfNoneMatch' => $context->conditional ? ($etags[$this->getProvider()->id()] ?? NULL) : NULL,
      ]));
    }
    catch (AwsException $e) {
      $status = (int) ($e->getStatusCode() ?? 0);
      $context->recordResponse($status, (int) ((hrtime(TRUE) - $started) / 1e6));
      if ($status === 304) {
        $context->notModified = TRUE;
        $context->notes[] = 'S3 object unchanged (ETag match).';
        return;
      }
      throw new ProviderException('S3 GetObject failed: ' . $e->getAwsErrorCode() . ' ' . $e->getAwsErrorMessage(), $status, $status >= 500 || $status === 429 || $status === 0, NULL, $e);
    }
    $status = (int) ($result['@metadata']['statusCode'] ?? 200);
    $context->recordResponse($status, (int) ((hrtime(TRUE) - $started) / 1e6));
    if ($status === 304) {
      @unlink($target);
      $context->notModified = TRUE;
      $context->notes[] = 'S3 object unchanged (ETag match).';
      return;
    }
    $size = (int) ($result['ContentLength'] ?? filesize($target));
    if ($size > 524288000) {
      throw new ProviderException('S3 object is larger than 500 MB.');
    }
    try {
      yield from $this->fileReader->iterate($target, $this->filePointer);
      $context->pages = 1;
      $context->complete = TRUE;
      if (!$context->dryRun && !empty($result['ETag'])) {
        $etags[$this->getProvider()->id()] = (string) $result['ETag'];
        $this->state->set(self::ETAG_STATE, $etags);
      }
    }
    finally {
      @unlink($target);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function testConnection(): ConnectionTestResult {
    [$bucket, $key] = $this->location();
    $started = hrtime(TRUE);
    try {
      $head = $this->client()->headObject(['Bucket' => $bucket, 'Key' => $key]);
      return new ConnectionTestResult(TRUE, sprintf('Object s3://%s/%s is readable (%d bytes).', $bucket, $key, (int) $head['ContentLength']), 200, (int) ((hrtime(TRUE) - $started) / 1e6));
    }
    catch (AwsException $e) {
      return new ConnectionTestResult(FALSE, 'S3 HeadObject failed: ' . $e->getAwsErrorCode(), (int) $e->getStatusCode());
    }
  }

  /**
   * {@inheritdoc}
   */
  public function mapRecord(array $raw): array {
    $loc = $raw['Location'] ?? [];
    return [
      'external_id' => $this->value($raw, 'external_id', 'JobKey'),
      'title' => $this->value($raw, 'title', 'Title'),
      'organization' => $raw['Employer'] ?? NULL,
      'department' => $raw['Division'] ?? NULL,
      'description' => $raw['BodyHtml'] ?? NULL,
      'skills' => $raw['Tags'] ?? '',
      'locations' => [['city' => $loc['Locality'] ?? '', 'state' => $loc['AdminArea'] ?? '', 'country' => $loc['CountryCode'] ?? '', 'postal_code' => $loc['PostCode'] ?? '']],
      'salary' => isset($raw['Pay']) ? (string) $raw['Pay'] : NULL,
      'employment_type' => $raw['ContractType'] ?? NULL,
      'work_arrangement' => $raw['WorkModel'] ?? NULL,
      'posted' => $raw['PostedUtc'] ?? NULL,
      'closing' => $raw['ExpiresUtc'] ?? NULL,
      'apply_url' => $raw['Url'] ?? NULL,
      'status' => 'open',
    ];
  }

  /**
   * Bucket and key from configuration.
   *
   * @return array{0: string, 1: string}
   *   Bucket and key.
   */
  private function location(): array {
    $bucket = preg_replace('#^s3://#', '', rtrim($this->getProvider()->getFileLocation(), '/')) ?? '';
    $key = ltrim($this->getProvider()->getEndpoint(), '/');
    if (!preg_match('/^[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]$/', $bucket) || $key === '' || str_contains($key, '..')) {
      throw new ProviderException('Configure file location as s3://bucket and endpoint as the object key.');
    }
    return [$bucket, $key];
  }

  /**
   * Builds the S3 client.
   */
  private function client(): S3Client {
    $config = [
      'version' => '2006-03-01',
      'region' => getenv('AWS_REGION') ?: 'us-east-1',
      'http' => ['timeout' => $this->getProvider()->getTimeout(), 'connect_timeout' => 10, 'verify' => TRUE],
      'retries' => 3,
    ];
    if (($endpoint = $this->getProvider()->getBaseUrl()) !== '') {
      $this->urlPolicy->assertProviderUrl($endpoint);
      $config['endpoint'] = $endpoint;
      $config['use_path_style_endpoint'] = TRUE;
    }
    return new S3Client($config);
  }

}
