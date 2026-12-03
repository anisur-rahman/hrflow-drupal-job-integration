<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_search\Controller;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\Connection;
use Drupal\Core\Url;
use Drupal\hrflow_job_core\Enum\JobStatus;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Browse pages (departments, organizations, locations) and autocomplete.
 */
final class BrowseController extends ControllerBase {

  public function __construct(
    private readonly Connection $database,
    private readonly TimeInterface $time,
    private readonly ConfigFactoryInterface $settings,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('database'), $container->get('datetime.time'), $container->get('config.factory'));
  }

  /**
   * Active job counts per term of a taxonomy field.
   *
   * @return array<int, array{tid: int, name: string, count: int}>
   *   Rows ordered by count.
   */
  public function termCounts(string $field, int $limit = 0): array {
    $query = $this->database->select('node_field_data', 'n');
    $query->innerJoin("node__$field", 'f', 'f.entity_id = n.nid');
    $query->innerJoin('taxonomy_term_field_data', 't', "t.tid = f.{$field}_target_id");
    $query->innerJoin('node__field_job_status', 's', 's.entity_id = n.nid');
    $query->leftJoin('node__field_closing_date', 'c', 'c.entity_id = n.nid');
    $query->addField('t', 'tid');
    $query->addField('t', 'name');
    $query->addExpression('COUNT(DISTINCT n.nid)', 'count');
    $query->condition('n.type', 'job_listing')
      ->condition('n.status', 1)
      ->condition('s.field_job_status_value', JobStatus::publicValues(), 'IN');
    $open = $query->orConditionGroup()
      ->isNull('c.field_closing_date_value')
      ->condition('c.field_closing_date_value', gmdate('Y-m-d\TH:i:s', $this->time->getRequestTime()), '>=');
    $query->condition($open)->groupBy('t.tid')->groupBy('t.name')->orderBy('count', 'DESC')->orderBy('t.name');
    if ($limit) {
      $query->range(0, $limit);
    }
    return array_map(static fn($r) => ['tid' => (int) $r->tid, 'name' => (string) $r->name, 'count' => (int) $r->count], $query->execute()->fetchAll());
  }

  /**
   * Builds a browse page.
   */
  public function browse(string $type): array {
    [$field, $route, $heading, $intro] = match ($type) {
      'organization' => ['field_organization', 'view.hrflow_job_listings.page_organization', $this->t('Hiring organizations'), $this->t('Agencies and employers with open positions.')],
      'location' => ['field_state', 'view.hrflow_job_listings.page_location', $this->t('Locations'), $this->t('States and regions with open positions. Remote jobs are listed separately.')],
      default => ['field_department', 'view.hrflow_job_listings.page_department', $this->t('Departments'), $this->t('Hiring departments, divisions and teams.')],
    };
    $items = [];
    foreach ($this->termCounts($field) as $row) {
      $slug = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $row['name']) ?? '');
      $items[] = ['label' => $row['name'], 'count' => $row['count'], 'url' => Url::fromRoute($route, ['arg_0' => trim($slug, '-')])->toString()];
    }
    $build = [
      'intro' => ['#markup' => '<p class="usa-intro">' . $intro . '</p>'],
      'cards' => [
        '#theme' => 'hrflow_browse_cards',
        '#items' => $items,
        '#type' => $type,
        '#heading' => $heading,
        '#empty' => $this->t('There are no open positions right now.'),
      ],
    ];
    (new CacheableMetadata())->setCacheTags(['node_list:job_listing', 'taxonomy_term_list'])->setCacheMaxAge(900)->applyTo($build);
    return $build;
  }

  /**
   * Title callback.
   */
  public function title(string $type): string {
    return (string) match ($type) {
      'organization' => $this->t('Jobs by organization'),
      'location' => $this->t('Jobs by location'),
      default => $this->t('Jobs by department'),
    };
  }

  /**
   * Keyword autocomplete (job titles, skills, organizations).
   */
  public function autocomplete(Request $request): CacheableJsonResponse {
    $q = mb_substr(trim((string) $request->query->get('q', '')), 0, 64);
    $limit = (int) ($this->settings->get('hrflow_job_search.settings')->get('autocomplete_limit') ?: 8);
    $suggestions = [];
    if (mb_strlen($q) >= 2) {
      $like = $this->database->escapeLike($q) . '%';
      $titles = $this->database->select('node_field_data', 'n')->fields('n', ['title'])
        ->condition('n.type', 'job_listing')->condition('n.status', 1)
        ->condition('n.title', '%' . $this->database->escapeLike($q) . '%', 'LIKE')
        ->distinct()->range(0, $limit)->execute()->fetchCol();
      foreach ($titles as $title) {
        $suggestions[] = ['value' => $title, 'type' => 'title'];
      }
      $terms = $this->database->select('taxonomy_term_field_data', 't')->fields('t', ['name', 'vid'])
        ->condition('t.vid', ['technical_skills', 'organizations', 'job_categories'], 'IN')
        ->condition('t.name', $like, 'LIKE')->range(0, $limit)->execute()->fetchAll();
      foreach ($terms as $term) {
        $suggestions[] = ['value' => $term->name, 'type' => $term->vid === 'organizations' ? 'organization' : ($term->vid === 'technical_skills' ? 'skill' : 'category')];
      }
    }
    $response = new CacheableJsonResponse(array_slice($suggestions, 0, $limit));
    $response->addCacheableDependency((new CacheableMetadata())->setCacheContexts(['url.query_args:q'])->setCacheTags(['node_list:job_listing'])->setCacheMaxAge(600));
    return $response;
  }

}
