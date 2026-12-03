<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_search\Plugin\views\field;

use Drupal\hrflow_job_search\SalaryFormatter;
use Drupal\node\NodeInterface;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;

/**
 * Renders the published salary range with currency and period.
 */
#[ViewsField('hrflow_salary')]
final class HrflowSalary extends FieldPluginBase {

  /**
   * {@inheritdoc}
   */
  public function query(): void {
    // Rendered from the loaded entity; no extra query columns needed.
  }

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values): string|\Stringable|array {
    $node = $values->_entity ?? NULL;
    if (!$node instanceof NodeInterface) {
      return '';
    }
    return SalaryFormatter::format($node) ?? (string) $this->t('Salary not specified');
  }

}
