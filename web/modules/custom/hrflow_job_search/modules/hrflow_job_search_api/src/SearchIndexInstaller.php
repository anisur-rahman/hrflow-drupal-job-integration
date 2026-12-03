<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_search_api;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\search_api\IndexInterface;
use Drupal\search_api\Utility\FieldsHelperInterface;
use Drupal\search_api\Utility\PluginHelperInterface;

/**
 * Creates Search API servers, the job index and the faceted search View.
 *
 * Development uses the database backend ("hrflow_database"). Production
 * switches the index to "hrflow_solr" (see docs/search-api-solr.md and
 * "drush hrflow:search:use-solr"). The result is exported to config/sync.
 */
final class SearchIndexInstaller {

  /**
   * Indexed fields: id => [label, type, property path, boost].
   */
  public const FIELDS = [
    'title' => ['Job title', 'text', 'title', 8.0],
    'title_string' => ['Job title (sort)', 'string', 'title', 0.0],
    'body' => ['Job description', 'text', 'body', 1.0],
    'organization' => ['Organization', 'string', 'field_organization:entity:name', 0.0],
    'organization_text' => ['Organization (fulltext)', 'text', 'field_organization:entity:name', 3.0],
    'department' => ['Department', 'string', 'field_department:entity:name', 0.0],
    'category' => ['Job category', 'string', 'field_job_category:entity:name', 0.0],
    'skills' => ['Technical skills', 'string', 'field_skills:entity:name', 0.0],
    'skills_text' => ['Technical skills (fulltext)', 'text', 'field_skills:entity:name', 5.0],
    'city' => ['City', 'string', 'field_city', 0.0],
    'state' => ['State', 'string', 'field_state:entity:name', 0.0],
    'country' => ['Country', 'string', 'field_country:entity:name', 0.0],
    'locations' => ['Locations (fulltext)', 'text', 'field_locations', 2.0],
    'employment_type' => ['Employment type', 'string', 'field_employment_type:entity:name', 0.0],
    'work_arrangement' => ['Work arrangement', 'string', 'field_work_arrangement:entity:name', 0.0],
    'security_clearance' => ['Security clearance', 'string', 'field_security_clearance:entity:name', 0.0],
    'source' => ['Recruitment source', 'string', 'field_job_source:entity:name', 0.0],
    'salary_annual_max' => ['Salary (annual USD, max)', 'decimal', 'field_salary_annual_max', 0.0],
    'posted_date' => ['Posted date', 'date', 'field_posted_date', 0.0],
    'closing_date' => ['Closing date', 'date', 'field_closing_date', 0.0],
    'featured' => ['Featured', 'boolean', 'field_featured', 0.0],
    'status' => ['Published', 'boolean', 'status', 0.0],
    'uid' => ['Author', 'integer', 'uid', 0.0],
  ];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FieldsHelperInterface $fieldsHelper,
    private readonly ModuleExtensionList $moduleList,
    private readonly PluginHelperInterface $pluginHelper,
  ) {}

  /**
   * Creates everything (idempotent).
   */
  public function install(): void {
    $servers = $this->entityTypeManager->getStorage('search_api_server');
    if (!$servers->load('hrflow_database')) {
      $servers->create([
        'id' => 'hrflow_database',
        'name' => 'HRFlow database (development)',
        'description' => 'Database backend used when Solr is not available.',
        'backend' => 'search_api_db',
        'backend_config' => ['database' => 'default:default', 'min_chars' => 3, 'matching' => 'words', 'phrase' => 'bigram'],
      ])->save();
    }
    if (!$servers->load('hrflow_solr')) {
      $servers->create([
        'id' => 'hrflow_solr',
        'name' => 'HRFlow Apache Solr',
        'description' => 'SolrCloud backend (DDEV solr service locally; managed Solr in production). Credentials are injected from the environment in settings.php.',
        'status' => FALSE,
        'backend' => 'search_api_solr',
        'backend_config' => [
          'connector' => 'solr_cloud_basic_auth',
          'connector_config' => [
            'scheme' => 'http',
            'host' => 'solr',
            'port' => 8983,
            'path' => '/',
            'core' => 'hrflow',
            'collection' => 'hrflow',
            'username' => 'solr',
            'password' => '',
            'timeout' => 10,
            'index_timeout' => 15,
            'optimize_timeout' => 15,
            'finalize_timeout' => 30,
            'commit_within' => 1000,
            'solr_version' => '',
            'http_method' => 'AUTO',
            'skip_schema_check' => FALSE,
            'solr_install_dir' => '',
            'jmx' => FALSE,
            'jts' => FALSE,
            'checkpoints_collection' => '',
            'stats_cache' => 'org.apache.solr.search.stats.LRUStatsCache',
            'distrib' => TRUE,
            'context' => 'solr',
            'jmx_port' => 0,
          ],
          'retrieve_data' => FALSE,
          'highlight_data' => FALSE,
          'site_hash' => TRUE,
          'server_prefix' => '',
          'domain' => 'generic',
          'environment' => 'default',
          'optimize' => FALSE,
          'fallback_multiple' => FALSE,
          'rows' => 10,
          'index_single_documents_fallback_count' => 10,
          'index_empty_text_fields' => FALSE,
          'suppress_missing_languages' => FALSE,
        ],
      ])->save();
    }
    $index = $this->index();
    $this->view($index);
  }

  /**
   * Creates the hrflow_jobs index.
   */
  private function index(): IndexInterface {
    $storage = $this->entityTypeManager->getStorage('search_api_index');
    /** @var \Drupal\search_api\IndexInterface|null $index */
    $index = $storage->load('hrflow_jobs');
    if ($index) {
      return $index;
    }
    $index = $storage->create([
      'id' => 'hrflow_jobs',
      'name' => 'HRFlow job listings',
      'description' => 'Active job listings only. Closed, expired and unpublished jobs are excluded by the hrflow_active_job processor.',
      'server' => 'hrflow_database',
      'datasource_settings' => ['entity:node' => ['bundles' => ['default' => FALSE, 'selected' => ['job_listing']], 'languages' => ['default' => TRUE, 'selected' => []]]],
      'tracker_settings' => ['default' => ['indexing_order' => 'fifo']],
      'options' => ['index_directly' => TRUE, 'cron_limit' => 200, 'track_changes_in_references' => TRUE],
    ]);
    foreach (self::FIELDS as $id => [$label, $type, $path, $boost]) {
      $field = $this->fieldsHelper->createField($index, $id, [
        'label' => $label,
        'type' => $type,
        'datasource_id' => 'entity:node',
        'property_path' => $path,
      ]);
      if ($boost > 0) {
        $field->setBoost($boost);
      }
      $index->addField($field);
    }
    $processors = [
      'entity_status' => [],
      'content_access' => ['weights' => ['preprocess_query' => -30]],
      'hrflow_active_job' => [],
      'html_filter' => ['all_fields' => FALSE, 'fields' => ['body'], 'title' => TRUE, 'alt' => TRUE, 'tags' => ['h3' => 2, 'strong' => 2, 'b' => 2], 'weights' => ['preprocess_index' => -15, 'preprocess_query' => -15]],
      'ignorecase' => ['all_fields' => TRUE, 'fields' => [], 'weights' => ['preprocess_index' => -20, 'preprocess_query' => -20]],
      'tokenizer' => ['all_fields' => TRUE, 'fields' => [], 'spaces' => '', 'overlap_cjk' => 1, 'minimum_word_size' => '2', 'weights' => ['preprocess_index' => -6, 'preprocess_query' => -6]],
      'stopwords' => ['all_fields' => TRUE, 'fields' => [], 'stopwords' => ['a', 'an', 'and', 'are', 'as', 'at', 'be', 'for', 'in', 'is', 'of', 'on', 'or', 'the', 'to', 'with'], 'weights' => ['preprocess_index' => -5, 'preprocess_query' => -2]],
      'language_with_fallback' => [],
      'add_url' => [],
      'aggregated_field' => [],
      'rendered_item' => [],
    ];
    foreach ($processors as $id => $settings) {
      $processor = $this->pluginHelper->createProcessorPlugin($index, $id, $settings);
      $index->addProcessor($processor);
    }
    $index->save();
    return $index;
  }

  /**
   * Creates the faceted search View at /careers/search.
   */
  private function view(IndexInterface $index): void {
    $storage = $this->entityTypeManager->getStorage('view');
    if ($storage->load('hrflow_job_search')) {
      return;
    }
    $base = 'search_api_index_hrflow_jobs';
    $facet = static fn(string $field, string $label, string $identifier) => [
      'id' => "facets_$field",
      'table' => $base,
      'field' => "facets_$field",
      'relationship' => 'none',
      'group_type' => 'group',
      'admin_label' => '',
      'plugin_id' => 'facets_filter',
      'operator' => 'or',
      'value' => [],
      'group' => 1,
      'exposed' => TRUE,
      'expose' => ['operator_id' => '', 'label' => $label, 'description' => '', 'use_operator' => FALSE, 'operator' => "facets_{$field}_op", 'operator_limit_selection' => FALSE, 'operator_list' => [], 'identifier' => $identifier, 'required' => FALSE, 'remember' => FALSE, 'multiple' => TRUE, 'remember_roles' => ['authenticated' => 'authenticated'], 'reduce' => FALSE],
      'is_grouped' => FALSE,
      'reduce_duplicates' => FALSE,
      'hierarchy' => FALSE,
      'label_display' => 'visible',
      'facet' => [
        'show_numbers' => TRUE,
        'min_count' => 1,
        'hard_limit' => 20,
        'query_operator' => 'or',
        'missing' => FALSE,
        'missing_label' => 'others',
        'show_only_one_result' => FALSE,
        'depends_on_exposed_filter' => '',
        'processor_configs' => [
          'count_widget_order' => ['weights' => ['sort' => 30], 'settings' => ['sort' => 'DESC']],
          'display_value_widget_order' => ['weights' => ['sort' => 40], 'settings' => ['sort' => 'ASC']],
        ],
      ],
    ];
    $sort = static fn(string $id, string $field, string $order, string $label, string $identifier) => [
      'id' => $id,
      'table' => $base,
      'field' => $field,
      'relationship' => 'none',
      'group_type' => 'group',
      'admin_label' => '',
      'plugin_id' => 'search_api',
      'order' => $order,
      'exposed' => TRUE,
      'expose' => ['label' => $label, 'field_identifier' => $identifier],
    ];
    $filters = [
      'search_api_fulltext' => [
        'id' => 'search_api_fulltext',
        'table' => $base,
        'field' => 'search_api_fulltext',
        'relationship' => 'none',
        'group_type' => 'group',
        'admin_label' => '',
        'plugin_id' => 'search_api_fulltext',
        'operator' => 'and',
        'value' => '',
        'group' => 1,
        'exposed' => TRUE,
        'expose' => ['operator_id' => 'search_api_fulltext_op', 'label' => 'Search jobs', 'description' => 'Title, description, skills, organization and location. Results are ranked by relevance.', 'use_operator' => FALSE, 'operator' => 'search_api_fulltext_op', 'operator_limit_selection' => FALSE, 'operator_list' => [], 'identifier' => 'keys', 'required' => FALSE, 'remember' => FALSE, 'multiple' => FALSE, 'remember_roles' => ['authenticated' => 'authenticated'], 'placeholder' => 'Try “drupal remote” or “machine learning”', 'expose_fields' => FALSE, 'searched_fields_id' => 'search_api_fulltext_searched_fields'],
        'is_grouped' => FALSE,
        'group_info' => [],
        'parse_mode' => 'terms',
        'min_length' => 2,
        'fields' => [],
      ],
      'facets_category' => $facet('category', 'Job category', 'category'),
      'facets_work_arrangement' => $facet('work_arrangement', 'Work arrangement', 'arrangement'),
      'facets_employment_type' => $facet('employment_type', 'Employment type', 'type'),
      'facets_organization' => $facet('organization', 'Organization', 'org'),
      'facets_state' => $facet('state', 'State', 'state'),
      'facets_skills' => $facet('skills', 'Technical skills', 'skill'),
      'facets_security_clearance' => $facet('security_clearance', 'Security clearance', 'clearance'),
      'facets_source' => $facet('source', 'Recruitment source', 'source'),
    ];
    $befFilters = [];
    foreach (array_keys($filters) as $key) {
      $befFilters[$key] = ['plugin_id' => $key === 'search_api_fulltext' ? 'default' : 'bef', 'advanced' => ['sort_options' => FALSE, 'placeholder_text' => '', 'rewrite' => ['filter_rewrite_values' => '', 'filter_rewrite_values_key' => FALSE], 'collapsible' => FALSE, 'collapsible_disable_automatic_open' => FALSE, 'is_secondary' => in_array($key, ['facets_skills', 'facets_security_clearance', 'facets_source', 'facets_organization'], TRUE)]];
      if ($key !== 'search_api_fulltext') {
        $befFilters[$key] += ['select_all_none' => FALSE, 'select_all_none_nested' => FALSE, 'display_inline' => FALSE];
      }
    }
    $storage->create([
      'id' => 'hrflow_job_search',
      'label' => 'HRFlow Job Search (Search API)',
      'module' => 'views',
      'description' => 'Relevance-ranked, faceted job search powered by Search API (database or Solr backend).',
      'tag' => 'HRFlow',
      'base_table' => $base,
      'base_field' => 'search_api_id',
      'display' => [
        'default' => [
          'id' => 'default',
          'display_title' => 'Default',
          'display_plugin' => 'default',
          'position' => 0,
          'display_options' => [
            'title' => 'Search jobs',
            'access' => ['type' => 'perm', 'options' => ['perm' => 'access content']],
            'cache' => ['type' => 'search_api_tag', 'options' => []],
            'query' => ['type' => 'search_api_query', 'options' => ['bypass_access' => FALSE, 'skip_access' => FALSE, 'preserve_facet_query_args' => FALSE]],
            'exposed_form' => [
              'type' => 'bef',
              'options' => [
                'submit_button' => 'Search',
                'reset_button' => TRUE,
                'reset_button_label' => 'Reset filters',
                'exposed_sorts_label' => 'Sort by',
                'expose_sort_order' => FALSE,
                'sort_asc_label' => 'Asc',
                'sort_desc_label' => 'Desc',
                'text_input_required' => '',
                'text_input_required_format' => 'basic_html',
                'bef' => [
                  'general' => ['autosubmit' => FALSE, 'autosubmit_exclude_textfield' => TRUE, 'autosubmit_textfield_delay' => 500, 'autosubmit_textfield_minimum_length' => 3, 'autosubmit_hide' => FALSE, 'input_required' => FALSE, 'allow_secondary' => TRUE, 'secondary_label' => 'More filters', 'secondary_open' => FALSE, 'reset_button_always_show' => FALSE],
                  'sort' => ['plugin_id' => 'default', 'advanced' => ['combine' => FALSE, 'combine_rewrite' => '', 'reset' => FALSE, 'reset_label' => '', 'collapsible' => FALSE, 'collapsible_label' => 'Sort options', 'is_secondary' => FALSE]],
                  'pager' => ['plugin_id' => 'default', 'advanced' => ['is_secondary' => FALSE]],
                  'filter' => $befFilters,
                ],
              ],
            ],
            'pager' => ['type' => 'full', 'options' => ['items_per_page' => 10, 'offset' => 0, 'quantity' => 9, 'pagination_heading_level' => 'h2', 'id' => 0, 'total_pages' => NULL, 'tags' => ['first' => '« First', 'previous' => '‹ Previous', 'next' => 'Next ›', 'last' => 'Last »'], 'expose' => ['items_per_page' => FALSE, 'items_per_page_label' => 'Items per page', 'items_per_page_options' => '10, 20', 'items_per_page_options_all' => FALSE, 'items_per_page_options_all_label' => '- All -', 'offset' => FALSE, 'offset_label' => 'Offset']]],
            'style' => ['type' => 'default', 'options' => ['grouping' => [], 'row_class' => 'hrflow-results__item', 'default_row_class' => FALSE, 'uses_fields' => FALSE]],
            'row' => ['type' => 'search_api', 'options' => ['view_modes' => ['entity:node' => ['job_listing' => 'teaser']]]],
            'fields' => [],
            'filters' => $filters,
            'filter_groups' => ['operator' => 'AND', 'groups' => ['1' => 'AND']],
            'sorts' => [
              'search_api_relevance' => $sort('search_api_relevance', 'search_api_relevance', 'DESC', 'Relevance', 'relevance'),
              'posted_date' => $sort('posted_date', 'posted_date', 'DESC', 'Newest first', 'newest'),
              'salary_annual_max' => $sort('salary_annual_max', 'salary_annual_max', 'DESC', 'Highest salary', 'salary'),
            ],
            'header' => [
              'result' => ['id' => 'result', 'table' => 'views', 'field' => 'result', 'relationship' => 'none', 'group_type' => 'group', 'admin_label' => '', 'plugin_id' => 'result', 'empty' => FALSE, 'content' => '<p class="hrflow-result-count" role="status" aria-live="polite">Showing @start–@end of @total jobs</p>'],
            ],
            'empty' => ['area_text_custom' => ['id' => 'area_text_custom', 'table' => 'views', 'field' => 'area_text_custom', 'relationship' => 'none', 'group_type' => 'group', 'admin_label' => '', 'plugin_id' => 'text_custom', 'empty' => TRUE, 'tokenize' => FALSE, 'content' => '<div class="hrflow-empty" role="status"><h2>No jobs match your search</h2><p>Check the spelling, use fewer words, or remove a filter.</p></div>']],
            'arguments' => [],
            'relationships' => [],
            'use_ajax' => FALSE,
            'display_extenders' => [],
          ],
        ],
        'page_search' => [
          'id' => 'page_search',
          'display_title' => 'Search page',
          'display_plugin' => 'page',
          'position' => 1,
          'display_options' => ['path' => 'careers/search', 'display_extenders' => [], 'display_description' => 'Faceted, relevance-ranked job search.'],
        ],
      ],
    ])->save();
  }

}
