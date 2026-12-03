<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_search\Plugin\views\filter;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Form\FormStateInterface;
use Drupal\views\Attribute\ViewsFilter;
use Drupal\views\Plugin\views\filter\FilterPluginBase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Filters jobs posted in the last N days or closing in the next N days.
 */
#[ViewsFilter('hrflow_posted_within')]
final class HrflowPostedWithin extends FilterPluginBase {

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
   * Time.
   */
  protected TimeInterface $time;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = new static($configuration, $plugin_id, $plugin_definition);
    $instance->database = $container->get('database');
    $instance->time = $container->get('datetime.time');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function defineOptions(): array {
    $options = parent::defineOptions();
    $options['date_field'] = ['default' => 'field_posted_date'];
    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function buildOptionsForm(&$form, FormStateInterface $form_state): void {
    parent::buildOptionsForm($form, $form_state);
    $form['date_field'] = [
      '#type' => 'radios',
      '#title' => $this->t('Date'),
      '#options' => ['field_posted_date' => $this->t('Posted in the last N days'), 'field_closing_date' => $this->t('Closing in the next N days')],
      '#default_value' => $this->options['date_field'],
    ];
  }

  /**
   * {@inheritdoc}
   */
  protected function valueForm(&$form, FormStateInterface $form_state): void {
    $closing = $this->options['date_field'] === 'field_closing_date';
    $form['value'] = [
      '#type' => 'select',
      '#title' => $closing ? $this->t('Closing date') : $this->t('Date posted'),
      '#options' => $closing
        ? ['' => $this->t('Any time'), '7' => $this->t('Closes within 7 days'), '30' => $this->t('Closes within 30 days'), '90' => $this->t('Closes within 90 days')]
        : ['' => $this->t('Any time'), '1' => $this->t('Last 24 hours'), '7' => $this->t('Last 7 days'), '14' => $this->t('Last 14 days'), '30' => $this->t('Last 30 days')],
      '#default_value' => $this->value,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function acceptExposedInput($input): bool {
    $value = $input[$this->options['expose']['identifier']] ?? '';
    return parent::acceptExposedInput($input) && is_string($value) && ctype_digit($value);
  }

  /**
   * {@inheritdoc}
   */
  public function query(): void {
    $days = is_array($this->value) ? (int) reset($this->value) : (int) $this->value;
    if ($days <= 0) {
      return;
    }
    $this->ensureMyTable();
    $now = $this->time->getRequestTime();
    if ($this->options['date_field'] === 'field_closing_date') {
      $sub = $this->database->select('node__field_closing_date', 'd')->fields('d', ['entity_id'])
        ->condition('d.field_closing_date_value', gmdate('Y-m-d\TH:i:s', $now + $days * 86400), '<=');
    }
    else {
      $sub = $this->database->select('node__field_posted_date', 'd')->fields('d', ['entity_id'])
        ->condition('d.field_posted_date_value', gmdate('Y-m-d', $now - $days * 86400), '>=');
    }
    $this->query->addWhere($this->options['group'], "$this->tableAlias.nid", $sub, 'IN');
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheMaxAge(): int {
    return 3600;
  }

}
