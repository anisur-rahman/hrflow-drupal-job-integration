<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_search\Plugin\views\filter;

use Drupal\Core\Database\Connection;
use Drupal\Core\Form\FormStateInterface;
use Drupal\views\Attribute\ViewsFilter;
use Drupal\views\Plugin\views\filter\FilterPluginBase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Filters a taxonomy reference field by canonical term keys.
 *
 * Core taxonomy filters store term IDs, which differ between environments
 * and multisites. Canonical keys (field_canonical_key, e.g. "remote" or
 * "ai_ml") are stable, so exported Views configuration is portable.
 */
#[ViewsFilter('hrflow_term_key')]
final class HrflowTermKey extends FilterPluginBase {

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
    $options['field_name'] = ['default' => 'field_job_category'];
    $options['value'] = ['default' => []];
    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function canExpose(): bool {
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function buildOptionsForm(&$form, FormStateInterface $form_state): void {
    parent::buildOptionsForm($form, $form_state);
    $form['field_name'] = [
      '#type' => 'select',
      '#title' => $this->t('Taxonomy field'),
      '#options' => array_combine(self::fields(), self::fields()),
      '#default_value' => $this->options['field_name'],
    ];
  }

  /**
   * {@inheritdoc}
   */
  protected function valueForm(&$form, FormStateInterface $form_state): void {
    $form['value'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Canonical keys'),
      '#description' => $this->t('Comma separated, e.g. remote or ai_ml,devops.'),
      '#default_value' => implode(',', (array) $this->value),
    ];
  }

  /**
   * {@inheritdoc}
   */
  protected function valueSubmit($form, FormStateInterface $form_state): void {
    $keys = array_filter(array_map('trim', explode(',', (string) $form_state->getValue(['options', 'value']))));
    $form_state->setValue(['options', 'value'], array_values($keys));
  }

  /**
   * {@inheritdoc}
   */
  public function query(): void {
    $field = $this->options['field_name'];
    $keys = array_values(array_filter((array) $this->value, 'is_string'));
    if (!$keys || !in_array($field, self::fields(), TRUE)) {
      return;
    }
    $this->ensureMyTable();
    $sub = $this->database->select("node__$field", 'f')->fields('f', ['entity_id']);
    $sub->innerJoin('taxonomy_term__field_canonical_key', 'k', "k.entity_id = f.{$field}_target_id");
    $sub->condition('k.field_canonical_key_value', $keys, 'IN');
    $this->query->addWhere($this->options['group'], "$this->tableAlias.nid", $sub, 'IN');
  }

  /**
   * {@inheritdoc}
   */
  public function adminSummary(): string {
    return $this->options['field_name'] . ' in ' . implode(', ', (array) $this->value);
  }

  /**
   * Taxonomy reference fields supported.
   *
   * @return string[]
   *   Field names.
   */
  public static function fields(): array {
    return ['field_job_category', 'field_work_arrangement', 'field_employment_type', 'field_job_source', 'field_security_clearance', 'field_experience_level', 'field_skills', 'field_country', 'field_state'];
  }

}
