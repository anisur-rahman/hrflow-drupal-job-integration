<?php

declare(strict_types=1);

namespace Drupal\Tests\hrflow_job_import\Unit;

use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Cache\NullBackend;
use Drupal\hrflow_job_core\Taxonomy\CanonicalTermRegistry;
use Drupal\hrflow_job_import\Service\SalaryNormalizer;
use Drupal\Tests\UnitTestCase;

/**
 * Shared fixtures for unit tests.
 */
abstract class NormalizationTestBase extends UnitTestCase {

  /**
   * Import settings used by tests (mirrors config/install).
   */
  protected const SETTINGS = [
    'currencies' => ['USD' => 1.0, 'CAD' => 0.73, 'EUR' => 1.08, 'GBP' => 1.27, 'AUD' => 0.66],
    'annualization' => ['hour' => 2080, 'day' => 260, 'week' => 52, 'month' => 12, 'year' => 1],
    'allowed_apply_url_schemes' => ['https'],
    'blocked_apply_hosts' => ['localhost'],
  ];

  /**
   * Config factory stub.
   */
  protected function configFactory() {
    return $this->getConfigFactoryStub(['hrflow_job_import.settings' => self::SETTINGS]);
  }

  /**
   * Real canonical term registry reading the module's YAML.
   */
  protected function registry(): CanonicalTermRegistry {
    $list = $this->createMock(ModuleExtensionList::class);
    $list->method('getPath')->willReturn(dirname(__DIR__, 4) . '/hrflow_job_core');
    return new CanonicalTermRegistry($list, new NullBackend('test'));
  }

  /**
   * Salary normalizer.
   */
  protected function salary(): SalaryNormalizer {
    return new SalaryNormalizer($this->configFactory());
  }

}
