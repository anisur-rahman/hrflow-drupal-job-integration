<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_search\Hook;

use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\hrflow_job_search\JobPostingSchema;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\views\ViewExecutable;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Views data for HRFlow pseudo-fields and filters.
 */
final class SearchViewsHooks {

  use StringTranslationTrait;

  /**
   * Contextual displays and the vocabulary their argument refers to.
   */
  private const CONTEXTUAL = [
    'page_department' => ['departments', '@name jobs'],
    'page_organization' => ['organizations', 'Jobs at @name'],
    'page_location' => ['states', 'Jobs in @name'],
  ];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly RequestStack $requestStack,
    #[Autowire(service: 'hrflow_job_search.job_posting_schema')]
    private readonly JobPostingSchema $jobPostingSchema,
  ) {}

  /**
   * Adds JobPosting structured data to active job detail pages.
   */
  #[Hook('node_view')]
  public function nodeView(array &$build, NodeInterface $node, EntityViewDisplayInterface $display, string $view_mode): void {
    if ($node->bundle() !== 'job_listing' || $view_mode !== 'full') {
      return;
    }
    // Closing dates are compared with "now": cap caching accordingly.
    $build['#cache']['max-age'] = 3600;
    if ($schema = $this->jobPostingSchema->build($node)) {
      $build['#attached']['html_head'][] = [[
        '#type' => 'html_tag',
        '#tag' => 'script',
        '#attributes' => ['type' => 'application/ld+json'],
        '#value' => Markup::create(json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)),
      ], 'hrflow_job_posting',
      ];
    }
  }

  /**
   * Uses the real term name (with its capitalization) in contextual titles.
   */
  #[Hook('views_pre_render')]
  public function viewsPreRender(ViewExecutable $view): void {
    if ($view->id() !== 'hrflow_job_listings' || !isset(self::CONTEXTUAL[$view->current_display]) || empty($view->args[0])) {
      return;
    }
    [$vid, $pattern] = self::CONTEXTUAL[$view->current_display];
    $name = str_replace('-', ' ', (string) $view->args[0]);
    $terms = $this->entityTypeManager->getStorage('taxonomy_term')->loadByProperties(['vid' => $vid, 'name' => $name]);
    if ($term = reset($terms)) {
      $title = strtr($pattern, ['@name' => $term->label()]);
      $view->setTitle($title);
      // Also use it for the HTML <title>, which core derives from the route.
      $route = $this->requestStack->getCurrentRequest()?->attributes->get('_route_object');
      if ($route && $view->display_handler->getPluginId() === 'page') {
        $route->setDefault('_title', $title);
        $route->setDefault('_title_callback', NULL);
      }
    }
  }

  /**
   * Implements hook_views_data_alter().
   */
  #[Hook('views_data_alter')]
  public function viewsDataAlter(array &$data): void {
    $data['node_field_data']['hrflow_keyword'] = [
      'title' => $this->t('Job keywords (HRFlow)'),
      'help' => $this->t('Searches title, description, organization, skills and categories, with synonym expansion.'),
      'filter' => ['id' => 'hrflow_keyword', 'field' => 'nid'],
    ];
    $data['node_field_data']['hrflow_salary_range'] = [
      'title' => $this->t('Salary range, normalized (HRFlow)'),
      'help' => $this->t('Compares annual USD-equivalent salaries so hourly and annual pay in different currencies can be filtered together.'),
      'filter' => ['id' => 'hrflow_salary_range', 'field' => 'nid'],
    ];
    $data['node_field_data']['hrflow_active_job'] = [
      'title' => $this->t('Active job (HRFlow)'),
      'help' => $this->t('Published lifecycle status and closing date not yet passed.'),
      'filter' => ['id' => 'hrflow_active_job', 'field' => 'nid'],
    ];
    $data['node_field_data']['hrflow_term_key'] = [
      'title' => $this->t('Canonical taxonomy key (HRFlow)'),
      'help' => $this->t('Filters a taxonomy reference field by canonical term keys (stable across environments, unlike term IDs).'),
      'filter' => ['id' => 'hrflow_term_key', 'field' => 'nid'],
    ];
    $data['node_field_data']['hrflow_posted_within'] = [
      'title' => $this->t('Posted within (HRFlow)'),
      'help' => $this->t('Jobs posted in the last N days.'),
      'filter' => ['id' => 'hrflow_posted_within', 'field' => 'nid'],
    ];
    $data['node_field_data']['hrflow_salary'] = [
      'title' => $this->t('Salary range, formatted (HRFlow)'),
      'help' => $this->t('Published salary with currency and period.'),
      'field' => ['id' => 'hrflow_salary', 'field' => 'nid', 'click sortable' => FALSE],
    ];
    $data['views']['hrflow_active_filters'] = [
      'title' => $this->t('Active filter summary (HRFlow)'),
      'help' => $this->t('Lists applied exposed filters with links to remove each one.'),
      'area' => ['id' => 'hrflow_active_filters'],
    ];
  }

}
