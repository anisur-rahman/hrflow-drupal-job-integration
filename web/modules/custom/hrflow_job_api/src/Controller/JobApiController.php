<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_api\Controller;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Url;
use Drupal\hrflow_job_api\JobSerializer;
use Drupal\hrflow_job_core\Enum\JobStatus;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Yaml\Yaml;

/**
 * Read-only public JSON API.
 *
 * Only published, active jobs are returned (entity access is checked and
 * the lifecycle/closing date filters always apply). Responses carry cache
 * tags so they are invalidated when jobs change.
 */
final class JobApiController extends ControllerBase {

  private const MAX_PER_PAGE = 100;

  public function __construct(
    private readonly JobSerializer $serializer,
    private readonly Connection $database,
    private readonly TimeInterface $time,
    private readonly ModuleExtensionList $moduleList,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('hrflow_job_api.serializer'), $container->get('database'), $container->get('datetime.time'), $container->get('extension.list.module'));
  }

  /**
   * GET /api/v1/jobs.
   */
  public function jobs(Request $request): JsonResponse {
    $q = $request->query;
    $page = max(1, (int) $q->get('page', 1));
    $perPage = (int) $q->get('per_page', 20);
    if ($perPage < 1 || $perPage > self::MAX_PER_PAGE) {
      return $this->error(400, 'invalid_parameter', sprintf('per_page must be between 1 and %d.', self::MAX_PER_PAGE));
    }
    $sort = (string) $q->get('sort', 'newest');
    if (!in_array($sort, ['newest', 'oldest', 'salary', 'closing'], TRUE)) {
      return $this->error(400, 'invalid_parameter', 'sort must be one of newest, oldest, salary, closing.');
    }
    $salaryMin = $q->get('salary_min');
    if ($salaryMin !== NULL && (!is_numeric($salaryMin) || $salaryMin < 0)) {
      return $this->error(400, 'invalid_parameter', 'salary_min must be a non-negative number (annual USD equivalent).');
    }

    $query = $this->activeQuery();
    if ($keyword = trim((string) $q->get('keyword', ''))) {
      $keyword = mb_substr($keyword, 0, 100);
      $query->condition($query->orConditionGroup()
        ->condition('title', $keyword, 'CONTAINS')
        ->condition('body.value', $keyword, 'CONTAINS')
        ->condition('field_skills.entity.name', $keyword, 'CONTAINS')
        ->condition('field_organization.entity.name', $keyword, 'CONTAINS'));
    }
    foreach (['department' => 'field_department', 'organization' => 'field_organization', 'category' => 'field_job_category'] as $param => $field) {
      if ($value = trim((string) $q->get($param, ''))) {
        ctype_digit($value) ? $query->condition($field, (int) $value) : $query->condition("$field.entity.name", $value);
      }
    }
    if ($location = trim((string) $q->get('location', ''))) {
      $query->condition($query->orConditionGroup()
        ->condition('field_state.entity.name', $location)
        ->condition('field_city', $location, 'CONTAINS')
        ->condition('field_locations', $location, 'CONTAINS'));
    }
    if ($q->get('remote') === '1' || $q->get('remote') === 'true') {
      $query->condition('field_work_arrangement.entity.field_canonical_key', 'remote');
    }
    if ($arrangement = $q->get('work_arrangement')) {
      $query->condition('field_work_arrangement.entity.field_canonical_key', (string) $arrangement);
    }
    if ($salaryMin !== NULL) {
      $query->condition('field_salary_annual_max', (float) $salaryMin, '>=');
    }
    $count = (clone $query)->count()->execute();
    match ($sort) {
      'oldest' => $query->sort('field_posted_date', 'ASC'),
      'salary' => $query->sort('field_salary_annual_max', 'DESC'),
      'closing' => $query->sort('field_closing_date', 'ASC'),
      default => $query->sort('field_posted_date', 'DESC'),
    };
    $query->sort('nid', 'DESC')->range(($page - 1) * $perPage, $perPage);
    $nodes = $this->entityTypeManager()->getStorage('node')->loadMultiple($query->execute());
    $data = array_values(array_map(fn(NodeInterface $n) => $this->serializer->summary($n), $nodes));
    $pages = (int) max(1, ceil($count / $perPage));
    $link = fn(int $p) => Url::fromRoute('hrflow_job_api.jobs', [], ['absolute' => TRUE, 'query' => ['page' => $p] + $q->all()])->toString();
    return $this->respond([
      'data' => $data,
      'meta' => ['total' => (int) $count, 'page' => $page, 'per_page' => $perPage, 'total_pages' => $pages, 'sort' => $sort],
      'links' => array_filter(['self' => $link($page), 'next' => $page < $pages ? $link($page + 1) : NULL, 'prev' => $page > 1 ? $link($page - 1) : NULL]),
    ], ['url.query_args']);
  }

  /**
   * GET /api/v1/jobs/{id}.
   */
  public function job(int $id): JsonResponse {
    $ids = $this->activeQuery()->condition('nid', $id)->execute();
    $node = $ids ? $this->entityTypeManager()->getStorage('node')->load($id) : NULL;
    if (!$node instanceof NodeInterface || !$node->access('view')) {
      return $this->error(404, 'not_found', 'No active job with this ID.');
    }
    $response = $this->respond(['data' => $this->serializer->full($node)]);
    $response->addCacheableDependency($node);
    return $response;
  }

  /**
   * GET /api/v1/jobs/stats.
   */
  public function stats(): JsonResponse {
    $total = (int) $this->activeQuery()->count()->execute();
    $by = fn(string $field) => $this->termCounts($field);
    return $this->respond([
      'data' => [
        'active_jobs' => $total,
        'by_source' => $by('field_job_source'),
        'by_work_arrangement' => $by('field_work_arrangement'),
        'by_employment_type' => $by('field_employment_type'),
        'by_category' => $by('field_job_category'),
        'generated' => gmdate('c', $this->time->getRequestTime()),
      ],
    ]);
  }

  /**
   * GET /api/v1/departments.
   */
  public function departments(): JsonResponse {
    return $this->respond(['data' => $this->termCounts('field_department', TRUE)]);
  }

  /**
   * GET /api/v1/organizations.
   */
  public function organizations(): JsonResponse {
    return $this->respond(['data' => $this->termCounts('field_organization', TRUE)]);
  }

  /**
   * GET /api/v1/locations.
   */
  public function locations(): JsonResponse {
    return $this->respond(['data' => $this->termCounts('field_state', TRUE)]);
  }

  /**
   * GET /api/v1/openapi.json.
   */
  public function openapi(): JsonResponse {
    $response = new CacheableJsonResponse($this->spec());
    $response->getCacheableMetadata()->setCacheMaxAge(3600);
    return $response;
  }

  /**
   * Human-readable API documentation at /api/docs.
   */
  public function docs(): array {
    $spec = $this->spec();
    $rows = [];
    foreach ($spec['paths'] as $path => $methods) {
      foreach ($methods as $method => $operation) {
        $params = array_map(static fn($p) => $p['name'], $operation['parameters'] ?? []);
        $rows[] = [strtoupper($method), ['data' => ['#markup' => '<code>' . htmlspecialchars($path) . '</code>']], $operation['summary'] ?? '', implode(', ', $params) ?: '—'];
      }
    }
    $base = Url::fromRoute('<front>', [], ['absolute' => TRUE])->toString();
    return [
      '#prefix' => '<div class="hrflow-api-docs usa-prose hrflow-prose">',
      '#suffix' => '</div>',
      'intro' => ['#markup' => '<p class="usa-intro">' . $this->t('A read-only JSON API for active job listings. No authentication is required; requests are limited to 300 per minute per client.') . '</p>'],
      'endpoints' => [
        '#type' => 'table',
        '#attributes' => ['class' => ['usa-table', 'usa-table--borderless', 'usa-table--stacked']],
        '#caption' => $this->t('Endpoints'),
        '#header' => [$this->t('Method'), $this->t('Path'), $this->t('Description'), $this->t('Query parameters')],
        '#rows' => $rows,
      ],
      'examples' => [
        '#markup' => '<h2>' . $this->t('Examples') . '</h2><pre tabindex="0" aria-label="Example requests"><code>curl "' . $base . 'api/v1/jobs?keyword=drupal&amp;remote=1&amp;salary_min=120000&amp;sort=salary"
curl "' . $base . 'api/v1/jobs/42"
curl "' . $base . 'api/v1/jobs/stats"</code></pre>
<h2>' . $this->t('Response format') . '</h2><pre tabindex="0" aria-label="Example response"><code>{
  "data": [ { "id": 42, "title": "Senior Drupal Developer", "organization": "…", "salary": { "min": 130000, "max": 175000, "currency": "USD", "period": "year" }, "apply_url": "https://…" } ],
  "meta": { "total": 106, "page": 1, "per_page": 20, "total_pages": 6, "sort": "newest" },
  "links": { "self": "…", "next": "…" }
}</code></pre>
<p>' . $this->t('Errors use <code>{"error": {"status": 400, "code": "invalid_parameter", "message": "…"}}</code>. The machine-readable specification is at <a href=":spec">/api/v1/openapi.json</a>. A Views REST export is also available at <a href=":export">/api/v1/jobs/export?_format=json</a> and an RSS feed at <a href=":rss">/careers/jobs/rss</a>.', [':spec' => '/api/v1/openapi.json', ':export' => '/api/v1/jobs/export?_format=json', ':rss' => '/careers/jobs/rss']) . '</p>',
      ],
      '#cache' => ['max-age' => 3600],
    ];
  }

  /**
   * Entity query for active, published jobs (access checked).
   */
  private function activeQuery(): QueryInterface {
    $query = $this->entityTypeManager()->getStorage('node')->getQuery()->accessCheck(TRUE)
      ->condition('type', 'job_listing')
      ->condition('status', 1)
      ->condition('field_job_status', JobStatus::publicValues(), 'IN');
    $now = gmdate('Y-m-d\TH:i:s', $this->time->getRequestTime());
    return $query->condition($query->orConditionGroup()->notExists('field_closing_date')->condition('field_closing_date', $now, '>='));
  }

  /**
   * Counts of active jobs per term.
   */
  private function termCounts(string $field, bool $withSlug = FALSE): array {
    $nids = $this->activeQuery()->execute();
    if (!$nids) {
      return [];
    }
    $query = $this->database->select("node__$field", 'f');
    $query->innerJoin('taxonomy_term_field_data', 't', "t.tid = f.{$field}_target_id");
    $query->addField('t', 'tid', 'id');
    $query->addField('t', 'name');
    $query->addExpression('COUNT(DISTINCT f.entity_id)', 'jobs');
    $query->condition('f.entity_id', array_values($nids), 'IN')->groupBy('t.tid')->groupBy('t.name')->orderBy('jobs', 'DESC')->orderBy('t.name');
    return array_map(static function ($row) use ($withSlug) {
      $out = ['id' => (int) $row->id, 'name' => $row->name, 'jobs' => (int) $row->jobs];
      if ($withSlug) {
        $out['slug'] = trim(strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $row->name) ?? ''), '-');
      }
      return $out;
    }, $query->execute()->fetchAll());
  }

  /**
   * Successful cacheable response.
   */
  private function respond(array $body, array $contexts = []): CacheableJsonResponse {
    $response = new CacheableJsonResponse($body, 200, ['X-Content-Type-Options' => 'nosniff']);
    $response->setEncodingOptions(JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $response->addCacheableDependency((new CacheableMetadata())
      ->setCacheTags(['node_list:job_listing', 'taxonomy_term_list', 'hrflow_job_stats'])
      ->setCacheContexts(array_merge(['user.permissions'], $contexts))
      ->setCacheMaxAge(900));
    return $response;
  }

  /**
   * Error response.
   */
  private function error(int $status, string $code, string $message): JsonResponse {
    return new JsonResponse(['error' => ['status' => $status, 'code' => $code, 'message' => $message]], $status);
  }

  /**
   * Loads the OpenAPI specification.
   */
  private function spec(): array {
    return Yaml::parseFile($this->moduleList->getPath('hrflow_job_api') . '/openapi/openapi.yaml');
  }

}
