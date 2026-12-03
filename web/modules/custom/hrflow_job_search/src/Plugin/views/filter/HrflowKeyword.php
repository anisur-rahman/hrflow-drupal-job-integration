<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_search\Plugin\views\filter;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\views\Attribute\ViewsFilter;
use Drupal\views\Plugin\views\filter\FilterPluginBase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Keyword search across title, description, organization, skills, categories.
 *
 * Every word must match at least one of those sources (AND of ORs). Words
 * are expanded with configured synonyms ("k8s" also finds "kubernetes").
 * Values are bound as placeholders and LIKE wildcards are escaped.
 */
#[ViewsFilter('hrflow_keyword')]
final class HrflowKeyword extends FilterPluginBase {

  // Property name is defined by the Views base class.
  // phpcs:disable Drupal.NamingConventions.ValidVariableName.LowerCamelName
  /**
   * {@inheritdoc}
   */
  public $no_operator = TRUE;
  // phpcs:enable

  /**
   * {@inheritdoc}
   */
  protected $alwaysMultiple = TRUE;

  /**
   * Database.
   */
  protected Connection $database;
  /**
   * Config factory.
   */
  protected ConfigFactoryInterface $configFactory;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = new static($configuration, $plugin_id, $plugin_definition);
    $instance->database = $container->get('database');
    $instance->configFactory = $container->get('config.factory');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function valueForm(&$form, FormStateInterface $form_state): void {
    $form['value'] = [
      '#type' => 'search',
      '#title' => $this->t('Keywords'),
      '#size' => 30,
      '#maxlength' => 128,
      '#default_value' => $this->value,
      '#attributes' => ['autocomplete' => 'off', 'data-hrflow-autocomplete' => 'true'],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function acceptExposedInput($input): bool {
    $value = $input[$this->options['expose']['identifier']] ?? '';
    return parent::acceptExposedInput($input) && is_string($value) && trim($value) !== '';
  }

  /**
   * {@inheritdoc}
   */
  public function query(): void {
    $value = is_array($this->value) ? (string) reset($this->value) : (string) $this->value;
    $words = $this->words($value);
    if (!$words) {
      return;
    }
    $this->ensureMyTable();
    $synonyms = $this->configFactory->get('hrflow_job_search.settings')->get('synonyms') ?: [];
    $and = $this->database->condition('AND');
    foreach ($words as $word) {
      $variants = array_unique(array_filter([$word, $synonyms[mb_strtolower($word)] ?? NULL]));
      $or = $this->database->condition('OR');
      foreach ($variants as $variant) {
        $like = '%' . $this->database->escapeLike($variant) . '%';
        $or->condition("$this->tableAlias.title", $like, 'LIKE');
        $or->condition("$this->tableAlias.nid", $this->textSubquery('node__body', 'body_value', $like), 'IN');
        foreach (['field_organization', 'field_skills', 'field_job_category', 'field_department'] as $field) {
          $or->condition("$this->tableAlias.nid", $this->termSubquery($field, $like), 'IN');
        }
      }
      $and->condition($or);
    }
    $this->query->addWhere($this->options['group'], $and);
  }

  /**
   * Splits input into at most eight meaningful words.
   *
   * @return string[]
   *   Words.
   */
  private function words(string $value): array {
    $value = mb_substr(trim($value), 0, 128);
    preg_match_all('/"([^"]+)"|(\S+)/u', $value, $matches, PREG_SET_ORDER);
    $words = [];
    foreach ($matches as $match) {
      $word = trim($match[1] !== '' ? $match[1] : $match[2], " \t\n\r\0\x0B,;");
      if (mb_strlen($word) >= 2) {
        $words[] = $word;
      }
    }
    return array_slice(array_unique($words), 0, 8);
  }

  /**
   * Node IDs whose long text column matches.
   */
  private function textSubquery(string $table, string $column, string $like): SelectInterface {
    return $this->database->select($table, 't')->fields('t', ['entity_id'])->condition("t.$column", $like, 'LIKE');
  }

  /**
   * Node IDs referencing a term whose name matches.
   */
  private function termSubquery(string $field, string $like): SelectInterface {
    $query = $this->database->select("node__$field", 'f')->fields('f', ['entity_id']);
    $query->innerJoin('taxonomy_term_field_data', 'td', "td.tid = f.{$field}_target_id");
    return $query->condition('td.name', $like, 'LIKE');
  }

  /**
   * {@inheritdoc}
   */
  public function adminSummary(): string {
    return $this->isExposed() ? (string) $this->t('exposed') : (string) $this->value;
  }

}
