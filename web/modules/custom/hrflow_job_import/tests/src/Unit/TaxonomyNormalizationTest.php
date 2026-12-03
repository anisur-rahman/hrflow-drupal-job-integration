<?php

declare(strict_types=1);

namespace Drupal\Tests\hrflow_job_import\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Drupal\hrflow_job_core\Taxonomy\CanonicalTermRegistry;
use Drupal\hrflow_job_import\Service\LocationNormalizer;

/**
 * Canonical term resolution and location parsing.
 */
#[Group('hrflow')]
final class TaxonomyNormalizationTest extends NormalizationTestBase {

  /**
   * Provider spellings resolve to one canonical employment type.
   */
  #[DataProvider('employmentTypes')]
  public function testEmploymentTypeSynonyms(string $value, string $expected): void {
    $this->assertSame($expected, $this->registry()->resolveKey('employment_types', $value));
  }

  /**
   * Cases (all from different provider fixtures).
   */
  public static function employmentTypes(): array {
    return [
      ['Full-time', 'full_time'], ['Full Time', 'full_time'], ['FULL_TIME', 'full_time'], ['fulltime', 'full_time'],
      ['FULLTIME', 'full_time'], ['Full_Time', 'full_time'], ['FT', 'full_time'], ['Full-time Regular', 'full_time'],
      ['Part-time', 'part_time'], ['PARTTIME', 'part_time'], ['Contractor', 'contract'], ['Temp', 'temporary'],
    ];
  }

  /**
   * Work arrangement and clearance synonyms.
   */
  public function testOtherVocabularies(): void {
    $registry = $this->registry();
    $this->assertSame('remote', $registry->resolveKey('work_arrangements', 'Fully Remote'));
    $this->assertSame('onsite', $registry->resolveKey('work_arrangements', 'On-Site'));
    $this->assertSame('hybrid', $registry->resolveKey('work_arrangements', 'HYBRID_3_DAYS'));
    $this->assertSame('ts_sci', $registry->resolveKey('security_clearances', 'TS/SCI'));
    $this->assertSame('ai_ml', $registry->resolveKey('job_categories', 'AI and Machine Learning'));
    $this->assertNull($registry->resolveKey('work_arrangements', 'Moon base'));
    $this->assertSame('cloud_security_engineer', CanonicalTermRegistry::machineKey('Cloud Security Engineer'));
  }

  /**
   * Location strings from several providers.
   */
  public function testLocations(): void {
    $normalizer = new LocationNormalizer($this->registry());
    $this->assertSame(['city' => 'Bethesda', 'state' => 'MD', 'country' => 'us', 'postal_code' => ''], $normalizer->fromString('Bethesda, Maryland'));
    $this->assertSame(['city' => 'Arlington', 'state' => 'VA', 'country' => 'us', 'postal_code' => ''], $normalizer->fromString('US-VA-Arlington'));
    $this->assertSame('ca', $normalizer->fromString('Toronto, ON')['country']);
    $this->assertSame(['city' => 'London', 'state' => '', 'country' => 'gb', 'postal_code' => ''], $normalizer->fromString('London, United Kingdom'));
    $this->assertNull($normalizer->fromString('Remote'));
    $this->assertCount(2, $normalizer->normalizeList(['Austin, TX', ['city' => 'Austin', 'state' => 'Texas'], 'Denver, CO']));
  }

}
