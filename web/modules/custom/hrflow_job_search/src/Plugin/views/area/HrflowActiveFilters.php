<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_search\Plugin\views\area;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Url;
use Drupal\views\Attribute\ViewsArea;
use Drupal\views\Plugin\views\area\AreaPluginBase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Summary of applied exposed filters, each with a "remove" link.
 *
 * Rendered as a labelled list so screen reader users can review and remove
 * filters; each link is a plain URL, so the state is bookmarkable.
 */
#[ViewsArea('hrflow_active_filters')]
final class HrflowActiveFilters extends AreaPluginBase {

  /**
   * Entity type manager.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = new static($configuration, $plugin_id, $plugin_definition);
    $instance->entityTypeManager = $container->get('entity_type.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function render($empty = FALSE): array {
    $input = $this->view->getExposedInput();
    $chips = [];
    // During AJAX requests the current route is /views/ajax, so links are
    // built from the display's own path.
    $base = $this->view->hasUrl() ? $this->view->getUrl() : Url::fromRoute('<current>');
    $link = static function (array $query) use ($base): string {
      $url = clone $base;
      $query = array_filter($query, static fn($v) => $v !== '' && $v !== [] && $v !== NULL && $v !== 'All');
      return $url->setOption('query', $query)->toString();
    };
    $baseQuery = array_diff_key($input, ['page' => TRUE, '_wrapper_format' => TRUE, 'ajax_form' => TRUE, '_drupal_ajax' => TRUE]);
    foreach ($this->view->display_handler->getHandlers('filter') as $handler) {
      if (!$handler->isExposed()) {
        continue;
      }
      $identifier = $handler->options['expose']['identifier'];
      $value = $input[$identifier] ?? NULL;
      $label = (string) ($handler->options['expose']['label'] ?: $identifier);
      foreach ($this->describe($handler, $value) as $key => $text) {
        $query = $baseQuery;
        if (is_array($value) && $key !== NULL && !in_array($handler->getPluginId(), ['hrflow_salary_range'], TRUE)) {
          $query[$identifier] = array_values(array_diff($value, [$key]));
        }
        elseif ($handler->getPluginId() === 'hrflow_salary_range' && $key !== NULL) {
          $query[$identifier][$key] = '';
        }
        else {
          unset($query[$identifier]);
        }
        $chips[] = [
          'label' => $label,
          'value' => $text,
          'url' => $link($query),
        ];
      }
    }
    if (!$chips) {
      return [];
    }
    return [
      '#theme' => 'hrflow_active_filters',
      '#chips' => $chips,
      '#clear_url' => $link([]),
      '#cache' => ['contexts' => ['url.query_args']],
    ];
  }

  /**
   * Human readable values keyed by removable sub-value.
   *
   * @return array<int|string|null, string>
   *   Labels.
   */
  private function describe($handler, mixed $value): array {
    if ($value === NULL || $value === '' || $value === [] || $value === 'All') {
      return [];
    }
    $plugin = $handler->getPluginId();
    if ($plugin === 'hrflow_salary_range' && is_array($value)) {
      $out = [];
      if (($value['min'] ?? '') !== '') {
        $out['min'] = 'from $' . number_format((float) $value['min']);
      }
      if (($value['max'] ?? '') !== '') {
        $out['max'] = 'up to $' . number_format((float) $value['max']);
      }
      return $out;
    }
    if ($plugin === 'taxonomy_index_tid' || $plugin === 'taxonomy_index_tid_depth') {
      $tids = array_filter((array) $value, 'is_numeric');
      $terms = $tids ? $this->entityTypeManager->getStorage('taxonomy_term')->loadMultiple($tids) : [];
      $out = [];
      foreach ($terms as $tid => $term) {
        $out[$tid] = $term->label();
      }
      return $out;
    }
    if (is_array($value)) {
      $options = $handler->valueOptions ?? [];
      $out = [];
      foreach ($value as $item) {
        if ($item !== '' && $item !== 'All') {
          $out[$item] = (string) ($options[$item] ?? $item);
        }
      }
      return $out;
    }
    if ($plugin === 'hrflow_posted_within') {
      return [NULL => ($handler->options['date_field'] === 'field_closing_date' ? 'closes within ' : 'last ') . (int) $value . ' day(s)'];
    }
    if ($plugin === 'list_field' || $plugin === 'in_operator') {
      return [NULL => (string) ($handler->getValueOptions()[$value] ?? $value)];
    }
    return [NULL => mb_strimwidth((string) $value, 0, 60, '…')];
  }

}
