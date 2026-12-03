<?php

declare(strict_types=1);

namespace Drupal\Tests\hrflow_job_import\Kernel;

use Drupal\Core\Database\IntegrityConstraintViolationException;
use Drupal\Core\Database\Database;
use Drupal\hrflow_job_import\Exception\TransientImportException;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Group;

/**
 * End-to-end import pipeline against a real database with mocked HTTP.
 */
#[Group('hrflow')]
final class ImportPipelineTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'node', 'field', 'text', 'filter', 'options', 'datetime', 'link', 'taxonomy',
    'file', 'image', 'media', 'media_library', 'views', 'path', 'path_alias',
    'hrflow_job_core', 'hrflow_job_import', 'hrflow_job_import_test',
  ];

  /**
   * Http.
   */
  private MockHandler $http;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach (['user', 'node', 'taxonomy_term', 'file', 'media', 'path_alias'] as $type) {
      $this->installEntitySchema($type);
    }
    $this->installSchema('node', ['node_access']);
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('hrflow_job_import', ['hrflow_job_identity', 'hrflow_job_sync_run', 'hrflow_job_quarantine', 'hrflow_job_retry', 'hrflow_job_duplicate', 'hrflow_job_audit']);
    $this->installConfig(['system', 'filter', 'node', 'media', 'hrflow_job_core', 'hrflow_job_import']);
    $this->container->get('module_handler')->loadInclude('hrflow_job_core', 'install');
    _hrflow_job_core_ensure_body_field();
    hrflow_job_core_seed_canonical_terms();

    $this->setSetting('hrflow_allowed_provider_hosts', ['mockapi']);
    $this->setSetting('hrflow_allow_insecure_http_hosts', ['mockapi']);
    putenv('HRFLOW_USAJOBS_API_KEY=test-key');
    $this->config('hrflow_job_import.settings')->set('http_max_attempts', 1)->set('backoff_base_seconds', 60)->save();

    $this->http = new MockHandler();
    $this->container->set('http_client', new Client(['handler' => HandlerStack::create($this->http)]));
    $this->container->get('hrflow_job_import.api_client')->setSleeper(static fn() => NULL);
  }

  /**
   * Loads a fixture file.
   */
  private function fixture(string $name): array {
    return json_decode(file_get_contents(DRUPAL_ROOT . '/../data/' . $name), TRUE, 512, JSON_THROW_ON_ERROR);
  }

  /**
   * Queues a USAJOBS response page.
   */
  private function respondWith(array $doc, int $status = 200): void {
    $doc += ['page' => 1, 'total_pages' => 1];
    $this->http->append(new Response($status, ['Content-Type' => 'application/json'], json_encode($doc)));
  }

  /**
   * Runs a sync of the USAJOBS provider and drains the queue.
   */
  private function sync(array $options = []): array {
    $manager = $this->container->get('hrflow_job_import.sync_manager');
    $run = $manager->sync('usajobs_federal', $options + ['trigger' => 'test']);
    $queue = $this->container->get('queue')->get('hrflow_job_import', TRUE);
    $worker = $this->container->get('plugin.manager.queue_worker')->createInstance('hrflow_job_import');
    while ($item = $queue->claimItem()) {
      $worker->processItem($item->data);
      $queue->deleteItem($item);
    }
    return $this->container->get('hrflow_job_import.run_repository')->load((int) $run['run_id']);
  }

  /**
   * Counts job nodes, optionally only published ones.
   */
  private function countJobs(?bool $published = NULL): int {
    $query = $this->container->get('entity_type.manager')->getStorage('node')->getQuery()->accessCheck(FALSE)->condition('type', 'job_listing');
    if ($published !== NULL) {
      $query->condition('status', (int) $published);
    }
    return (int) $query->count()->execute();
  }

  /**
   * Initial import, idempotent re-import, updates and duplicate prevention.
   */
  public function testInitialImportAndIdempotency(): void {
    $doc = $this->fixture('usajobs.json');
    $this->respondWith($doc);
    $run = $this->sync();
    $this->assertSame('completed', $run['status']);
    $this->assertSame(17, (int) $run['fetched']);
    // One record appears twice in the feed: imported once.
    $this->assertSame(16, (int) $run['created']);
    $this->assertSame(1, (int) $run['duplicates']);
    $this->assertSame(16, $this->countJobs());
    // The closed and the expired jobs are stored but unpublished.
    $this->assertSame(14, $this->countJobs(TRUE));

    // Same feed again: nothing created, nothing updated.
    $this->respondWith($doc);
    $run = $this->sync();
    $this->assertSame(0, (int) $run['created']);
    $this->assertSame(0, (int) $run['updated']);
    $this->assertSame(16, (int) $run['unchanged']);
    $this->assertSame(16, $this->countJobs());

    // A changed title updates the existing node in place.
    $doc['jobs'][0]['title'] = 'Lead Drupal Developer';
    $this->respondWith($doc);
    $run = $this->sync();
    $this->assertSame(1, (int) $run['updated']);
    $this->assertSame(16, $this->countJobs());
    $nids = $this->container->get('entity_type.manager')->getStorage('node')->getQuery()->accessCheck(FALSE)->condition('field_external_id', 'USA-10001')->execute();
    $this->assertCount(1, $nids);
    $node = Node::load(reset($nids));
    $this->assertSame('Lead Drupal Developer', $node->label());
    $this->assertSame('updated', $node->get('field_job_status')->value);
    $this->assertSame('job_restricted_html', $node->get('body')->format);
  }

  /**
   * Invalid and malicious records are quarantined, never imported.
   */
  public function testInvalidRecordsAreQuarantined(): void {
    $this->respondWith($this->fixture('invalid-jobs.json'));
    $run = $this->sync();
    $this->assertSame(8, (int) $run['quarantined']);
    $this->assertSame(0, $this->countJobs());
    $reasons = Database::getConnection()->select('hrflow_job_quarantine', 'q')->fields('q', ['reason'])->execute()->fetchCol();
    $all = implode("\n", $reasons);
    $this->assertStringContainsString('External job ID is required', $all);
    // javascript: URLs have no host and are rejected as malformed.
    $this->assertStringContainsString('Application URL is malformed', $all);
    $this->assertStringContainsString('IP address', $all);
    $this->assertStringContainsString('Unsupported currency', $all);
  }

  /**
   * Reconciliation closes missing jobs only after a complete snapshot and grace period.
   */
  public function testReconciliationAndGracePeriod(): void {
    $this->respondWith($this->fixture('usajobs.json'));
    $this->sync();
    $v2 = $this->fixture('updates/usajobs-v2.json');
    unset($v2['_removed_job_ids']);

    // Default 24h grace: missing jobs are flagged, not closed.
    $this->respondWith($v2);
    $run = $this->sync();
    $this->assertSame(0, (int) $run['closed']);
    $flagged = Database::getConnection()->select('hrflow_job_identity', 'i')->isNotNull('missing_since')->countQuery()->execute()->fetchField();
    $this->assertSame(2, (int) $flagged);

    // With no grace period the next complete snapshot closes them.
    $this->config('hrflow_job_import.provider.usajobs_federal')->set('grace_period_hours', 0)->save();
    $this->respondWith($v2);
    $run = $this->sync();
    $this->assertSame(2, (int) $run['closed']);
    $this->assertSame('1', (string) $run['reconciled']);
  }

  /**
   * Provider failures never close or remove existing jobs.
   */
  public function testOutageAndEmptyResponsesAreSafe(): void {
    $this->config('hrflow_job_import.provider.usajobs_federal')->set('grace_period_hours', 0)->save();
    $this->respondWith($this->fixture('usajobs.json'));
    $this->sync();
    $published = $this->countJobs(TRUE);

    $this->http->append(new Response(503, ['Retry-After' => '30'], 'down'));
    $run = $this->sync();
    $this->assertSame('failed', $run['status']);
    $this->assertSame(503, (int) $run['http_status']);

    $this->http->append(new Response(200, [], '{"jobs": [ {"truncated'));
    $this->assertSame('failed', $this->sync()['status']);

    $this->http->append(new Response(401, [], ''));
    $this->assertStringContainsString('HTTP 401', (string) $this->sync()['error']);

    // A syntactically valid but empty snapshot must not wipe the provider.
    $this->respondWith(['jobs' => [], 'total_jobs' => 0]);
    $run = $this->sync();
    $this->assertSame(0, (int) $run['closed']);
    $this->assertSame($published, $this->countJobs(TRUE));

    // A partial snapshot (page 2 fails) is not reconciled either.
    $doc = $this->fixture('usajobs.json');
    $page1 = ['jobs' => array_slice($doc['jobs'], 0, 3), 'page' => 1, 'total_pages' => 2];
    $this->http->append(new Response(200, [], json_encode($page1)));
    $this->http->append(new Response(500, [], 'error'));
    $run = $this->sync();
    $this->assertSame('0', (string) $run['complete_snapshot']);
    $this->assertSame(0, (int) $run['closed']);
    $this->assertSame($published, $this->countJobs(TRUE));
  }

  /**
   * A lost insert race rolls back and becomes a retryable error.
   */
  public function testConcurrentInsertRace(): void {
    $this->respondWith($this->fixture('usajobs.json'));
    $run = $this->container->get('hrflow_job_import.sync_manager')->sync('usajobs_federal', ['trigger' => 'test']);
    $item = $this->container->get('queue')->get('hrflow_job_import', TRUE)->claimItem()->data;
    $this->container->get('state')->set('hrflow_test.race_external_id', $item['job']['external_id']);

    $importer = $this->container->get('hrflow_job_import.importer');
    try {
      $importer->import($item['job'], (int) $run['run_id']);
      $this->fail('Expected the lost race to raise a TransientImportException.');
    }
    catch (TransientImportException $e) {
      $this->assertStringContainsString('Concurrent insert', $e->getMessage());
    }
    // The node created by the losing worker was rolled back.
    $this->assertSame(0, $this->countJobs());
    // The retry then succeeds as an update of the winner's identity.
    $result = $importer->import($item['job'], (int) $run['run_id']);
    $this->assertSame('created', $result['result']);
    $this->assertSame(1, $this->countJobs());
    $rows = Database::getConnection()->select('hrflow_job_identity', 'i')->condition('external_id', $item['job']['external_id'])->countQuery()->execute()->fetchField();
    $this->assertSame(1, (int) $rows);
  }

  /**
   * Temporary failures back off exponentially, then dead-letter.
   */
  public function testRetryAndDeadLetter(): void {
    $item = ['run_id' => 1, 'provider_id' => 'usajobs_federal', 'job' => ['external_id' => 'X-1', 'title' => 'T'], 'attempt' => 0];
    $retries = $this->container->get('hrflow_job_import.retry_manager');
    $this->config('hrflow_job_import.settings')->set('max_retries', 2)->save();
    $this->assertTrue($retries->scheduleRetry($item, 'lock busy'));
    $this->assertTrue($retries->scheduleRetry(['attempt' => 1] + $item, 'lock busy'));
    $this->assertFalse($retries->scheduleRetry(['attempt' => 2] + $item, 'lock busy'));
    $this->assertSame(2, $retries->pendingCount());
    $dead = Database::getConnection()->select('hrflow_job_quarantine', 'q')->condition('type', 'dead_letter')->countQuery()->execute()->fetchField();
    $this->assertSame(1, (int) $dead);
    // Backoff: base 60s * 2^(attempt-1), plus up to 10% jitter.
    $this->assertGreaterThanOrEqual(240, $retries->delay(3));
    $this->assertLessThanOrEqual(264, $retries->delay(3));
    // Due retries are released back into the queue.
    Database::getConnection()->update('hrflow_job_retry')->fields(['available_at' => 0])->execute();
    $this->assertSame(2, $retries->releaseDue());
    $this->assertSame(0, $retries->pendingCount());
  }

  /**
   * Cross-provider duplicates are flagged for review, never merged.
   */
  public function testCrossProviderDuplicateFlagged(): void {
    $importer = $this->container->get('hrflow_job_import.importer');
    $base = [
      'source' => 'greenhouse',
      'requisition_number' => NULL,
      'title' => 'Python Full Stack Developer',
      'organization' => 'Enterprise Technology Group',
      'department' => NULL,
      'categories' => [],
      'description' => '',
      'responsibilities' => '',
      'required_qualifications' => '',
      'preferred_qualifications' => '',
      'skills' => [],
      'education' => NULL,
      'experience_level' => NULL,
      'locations' => [],
      'salary' => NULL,
      'employment_type' => NULL,
      'work_arrangement' => NULL,
      'security_clearance' => NULL,
      'posted_date' => NULL,
      'closing_at' => NULL,
      'source_updated_at' => NULL,
      'status' => 'open',
      'featured' => FALSE,
      'timezone' => 'UTC',
    ];
    $a = $importer->import(['provider_id' => 'greenhouse_enterprise', 'external_id' => '4030001', 'apply_url' => 'https://boards.greenhouse.example.com/enterprisetech/jobs/4030001?gh_src=agency'] + $base, 1);
    $b = $importer->import(['provider_id' => 'sftp_talentbridge', 'source' => 'sftp_agency', 'external_id' => 'TB-7700', 'apply_url' => 'https://boards.greenhouse.example.com/enterprisetech/jobs/4030001'] + $base, 2);
    $this->assertSame(1, $b['duplicates']);
    $row = Database::getConnection()->select('hrflow_job_duplicate', 'd')->fields('d')->execute()->fetchAssoc();
    $this->assertSame([min($a['nid'], $b['nid']), max($a['nid'], $b['nid'])], [(int) $row['nid'], (int) $row['duplicate_nid']]);
    $this->assertSame('apply_url', $row['reason']);
    $this->assertSame('pending', $row['status']);
    // Both listings still exist: nothing is merged automatically.
    $this->assertSame(2, $this->countJobs());
  }

  /**
   * The unique key on provider + external ID is enforced by the database.
   */
  public function testIdentityUniqueConstraint(): void {
    $insert = fn() => Database::getConnection()->insert('hrflow_job_identity')->fields(['provider_id' => 'p', 'external_id' => 'X-1', 'source' => 's', 'status' => 'active'])->execute();
    $insert();
    $this->expectException(IntegrityConstraintViolationException::class);
    $insert();
  }

  /**
   * Different spellings resolve to one term; expired jobs are unpublished.
   */
  public function testTaxonomyDedupAndExpiration(): void {
    $resolver = $this->container->get('hrflow_job_import.taxonomy_resolver');
    $tids = array_map(fn($v) => $resolver->resolve('employment_types', $v), ['Full-time', 'Full Time', 'FULL_TIME', 'fulltime']);
    $this->assertCount(1, array_unique($tids));
    $this->assertSame($resolver->resolve('technical_skills', 'Kubernetes'), $resolver->resolve('technical_skills', 'k8s'));

    $doc = $this->fixture('usajobs.json');
    $this->respondWith($doc);
    $this->sync();
    $nids = $this->container->get('entity_type.manager')->getStorage('node')->getQuery()->accessCheck(FALSE)->condition('field_external_id', 'USA-10001')->execute();
    $node = Node::load(reset($nids));
    $this->assertTrue($node->isPublished());
    $node->set('field_closing_date', '2020-01-01T00:00:00')->save();
    $expired = $this->container->get('hrflow_job_import.expiration_manager')->expire();
    $this->assertContains((int) $node->id(), $expired);
    $node = Node::load($node->id());
    $this->assertFalse($node->isPublished());
    $this->assertSame('expired', $node->get('field_job_status')->value);
  }

}
