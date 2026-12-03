<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_search\Plugin\views\filter;

use Drupal\Core\Database\Connection;
use Drupal\Core\Form\FormStateInterface;
use Drupal\views\Attribute\ViewsFilter;
use Drupal\views\Plugin\views\filter\FilterPluginBase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Salary range filter on normalized annual USD-equivalent amounts.
 *
 * Providers publish hourly, monthly and annual pay in several currencies.
 * Comparing raw numbers would be wrong, so this filter uses the calculated
 * field_salary_annual_min/max values (amount x annualization factor x
 * configured currency rate). A job matches when its range overlaps the
 * requested range. Jobs without a published salary are excluded only when
 * a salary filter is applied.
 */
#[ViewsFilter('hrflow_salary_range')]
final class HrflowSalaryRange extends FilterPluginBase {

  // Property name is defined by the Views base class.
  // phpcs:disable Drupal.NamingConventions.ValidVariableName.LowerCamelName
  /**
   * {@inheritdoc}
   */
  public $no_operator = TRUE;
  // phpcs:enable

  /**
   * Database.
   */
  protected Connection $database;

  public const STEPS = [40000, 60000, 80000, 100000, 120000, 140000, 160000, 180000, 200000];

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = new static($configuration, $plugin_id, $plugin_definition);
    $instance->database = $container->get('database');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function defineOptions(): array {
    $options = parent::defineOptions();
    $options['value'] = ['default' => ['min' => '', 'max' => '']];
    return $options;
  }

  /**
   * {@inheritdoc}
   */
  protected function valueForm(&$form, FormStateInterface $form_state): void {
    $options = ['' => $this->t('Any')];
    foreach (self::STEPS as $step) {
      $options[(string) $step] = '$' . number_format($step);
    }
    $form['value'] = ['#tree' => TRUE, '#type' => 'container', '#attributes' => ['class' => ['hrflow-salary-range']]];
    $form['value']['min'] = [
      '#type' => 'select',
      '#title' => $this->t('Minimum annual salary'),
      '#options' => $options,
      '#default_value' => $this->value['min'] ?? '',
    ];
    $form['value']['max'] = [
      '#type' => 'select',
      '#title' => $this->t('Maximum annual salary'),
      '#options' => $options,
      '#default_value' => $this->value['max'] ?? '',
    ];
    $form['value']['note'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->t('USD equivalent per year. Hourly pay is annualized (2,080 hours) and other currencies are converted at configured reference rates.'),
      '#attributes' => ['class' => ['usa-hint', 'hrflow-salary-note']],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function acceptExposedInput($input): bool {
    $value = $input[$this->options['expose']['identifier']] ?? [];
    if (!is_array($value) || (($value['min'] ?? '') === '' && ($value['max'] ?? '') === '')) {
      return FALSE;
    }
    $this->value = ['min' => $value['min'] ?? '', 'max' => $value['max'] ?? ''];
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function query(): void {
    $min = is_numeric($this->value['min'] ?? NULL) ? (float) $this->value['min'] : NULL;
    $max = is_numeric($this->value['max'] ?? NULL) ? (float) $this->value['max'] : NULL;
    if ($min === NULL && $max === NULL) {
      return;
    }
    $this->ensureMyTable();
    if ($min !== NULL) {
      $sub = $this->database->select('node__field_salary_annual_max', 's')->fields('s', ['entity_id'])->condition('s.field_salary_annual_max_value', $min, '>=');
      $this->query->addWhere($this->options['group'], "$this->tableAlias.nid", $sub, 'IN');
    }
    if ($max !== NULL) {
      $sub = $this->database->select('node__field_salary_annual_min', 's')->fields('s', ['entity_id'])->condition('s.field_salary_annual_min_value', $max, '<=');
      $this->query->addWhere($this->options['group'], "$this->tableAlias.nid", $sub, 'IN');
    }
  }

  /**
   * {@inheritdoc}
   */
  public function adminSummary(): string {
    return $this->isExposed() ? (string) $this->t('exposed') : sprintf('%s–%s', $this->value['min'] ?? '', $this->value['max'] ?? '');
  }

}
