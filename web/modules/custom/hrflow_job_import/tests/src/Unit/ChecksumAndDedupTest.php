<?php

declare(strict_types=1);

namespace Drupal\Tests\hrflow_job_import\Unit;

use PHPUnit\Framework\Attributes\Group;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\hrflow_job_import\Service\IdentityRepository;
use Drupal\hrflow_job_import\Service\JobChecksumGenerator;
use Drupal\hrflow_job_import\Service\JobDeduplicator;
use Drupal\Tests\UnitTestCase;

/**
 * Tests for HRFlow import services.
 */
#[Group('hrflow')]
final class ChecksumAndDedupTest extends UnitTestCase {

  /**
   * A representative canonical job.
   */
  private function job(): array {
    return [
      'provider_id' => 'usajobs_federal',
      'source' => 'usajobs',
      'external_id' => 'USA-1',
      'requisition_number' => NULL,
      'title' => 'Senior Drupal Developer',
      'organization' => 'Agency',
      'department' => 'IT',
      'categories' => ['drupal', 'information_technology'],
      'description' => '<p>Hi</p>',
      'responsibilities' => '',
      'required_qualifications' => '',
      'preferred_qualifications' => '',
      'skills' => ['PHP', 'Drupal'],
      'education' => NULL,
      'experience_level' => 'Senior',
      'locations' => [['city' => 'Arlington', 'state' => 'VA', 'country' => 'us', 'postal_code' => '']],
      'salary' => ['min' => 100.0, 'max' => 200.0, 'currency' => 'USD', 'period' => 'year', 'annual_min_usd' => 100.0, 'annual_max_usd' => 200.0],
      'employment_type' => 'Full Time',
      'work_arrangement' => 'Hybrid',
      'security_clearance' => NULL,
      'posted_date' => '2026-12-01',
      'closing_at' => '2027-01-01T04:59:59',
      'source_updated_at' => '2026-12-01T13:00:00',
      'apply_url' => 'https://example.com/1',
      'status' => 'open',
      'featured' => FALSE,
    ];
  }

  /**
   * Checksums ignore key order, list order of skills and volatile fields.
   */
  public function testChecksumStable(): void {
    $generator = new JobChecksumGenerator();
    $a = $this->job();
    $b = array_reverse($a, TRUE);
    $b['skills'] = ['Drupal', 'PHP'];
    $b['source_updated_at'] = '2026-12-05T00:00:00';
    $this->assertSame($generator->generate($a), $generator->generate($b));
    $this->assertSame(64, strlen($generator->generate($a)));
  }

  /**
   * Business changes produce a different checksum.
   */
  public function testChecksumDetectsChanges(): void {
    $generator = new JobChecksumGenerator();
    $changed = $this->job();
    $changed['title'] = 'Lead Drupal Developer';
    $this->assertNotSame($generator->generate($this->job()), $generator->generate($changed));
    $salary = $this->job();
    $salary['salary']['max'] = 210.0;
    $this->assertNotSame($generator->generate($this->job()), $generator->generate($salary));
  }

  /**
   * Canonical URLs strip tracking parameters, case and trailing slashes.
   */
  public function testCanonicalUrl(): void {
    $dedup = new JobDeduplicator(new IdentityRepository($this->createMock(Connection::class)), $this->createMock(Connection::class), $this->createMock(TimeInterface::class));
    $this->assertSame(
      $dedup->canonicalUrl('https://boards.greenhouse.example.com/enterprisetech/jobs/4030001'),
      $dedup->canonicalUrl('https://Boards.Greenhouse.example.com/enterprisetech/jobs/4030001/?gh_src=agency&utm_source=x'),
    );
    $this->assertNotSame($dedup->canonicalUrl('https://a.example.com/jobs/1'), $dedup->canonicalUrl('https://a.example.com/jobs/2'));
    $this->assertNull($dedup->orgRequisitionKey(NULL, 'REQ-1'));
    $this->assertSame($dedup->orgRequisitionKey('ACME Corp', 'REQ-1'), $dedup->orgRequisitionKey(' acme  corp ', 'req-1'));
  }

}
