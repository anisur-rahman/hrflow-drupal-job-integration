<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\Connection;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Pager\PagerManagerInterface;
use Drupal\Core\Url;
use Drupal\hrflow_job_import\Service\QuarantineRepository;
use Drupal\hrflow_job_import\Service\SyncRunRepository;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Synchronization history, run details and quarantine record details.
 */
final class HistoryController extends ControllerBase {

  private const PER_PAGE = 50;

  public function __construct(
    private readonly SyncRunRepository $runs,
    private readonly QuarantineRepository $quarantine,
    private readonly PagerManagerInterface $pagerManager,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly Connection $database,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('hrflow_job_import.run_repository'),
      $container->get('hrflow_job_import.quarantine'),
      $container->get('pager.manager'),
      $container->get('date.formatter'),
      $container->get('database'),
    );
  }

  /**
   * Paged run history with a provider filter.
   */
  public function list(Request $request): array {
    $provider = $request->query->get('provider') ?: NULL;
    if ($provider !== NULL && !preg_match('/^[a-z0-9_]+$/', $provider)) {
      $provider = NULL;
    }
    $total = $this->runs->count($provider);
    $page = $this->pagerManager->createPager($total, self::PER_PAGE)->getCurrentPage();
    $rows = [];
    foreach ($this->runs->history($provider, self::PER_PAGE, $page * self::PER_PAGE) as $run) {
      $rows[] = [
        ['data' => ['#type' => 'link', '#title' => '#' . $run['run_id'], '#url' => Url::fromRoute('hrflow_job_import.history_run', ['run_id' => $run['run_id']])]],
        $this->dateFormatter->format((int) $run['started'], 'short'),
        $run['provider_id'],
        $run['trigger_type'] . ($run['dry_run'] ? ' (' . $this->t('dry run') . ')' : ''),
        $run['mode'] . ($run['complete_snapshot'] ? ' ✓' : ''),
        ['data' => $this->statusLabel($run['status']), 'class' => ['hrflow-status', 'hrflow-status--' . $run['status']]],
        $run['fetched'],
        $run['created'],
        $run['updated'],
        $run['unchanged'],
        $run['quarantined'] + $run['failed'],
        $run['closed'] + $run['expired'],
        $this->formatDuration((int) $run['duration_ms']),
      ];
    }
    $providers = $this->database->select('hrflow_job_sync_run', 'r')->fields('r', ['provider_id'])->distinct()->execute()->fetchCol();
    $links = [['title' => $this->t('All providers'), 'url' => Url::fromRoute('hrflow_job_import.history')]];
    foreach ($providers as $id) {
      $links[] = ['title' => $id, 'url' => Url::fromRoute('hrflow_job_import.history', [], ['query' => ['provider' => $id]])];
    }
    return [
      'filter' => ['#theme' => 'links', '#links' => $links, '#attributes' => ['class' => ['inline']], '#heading' => ['text' => $this->t('Filter by provider'), 'level' => 'h2', 'class' => ['visually-hidden']]],
      'table' => [
        '#type' => 'table',
        '#caption' => $this->t('Synchronization runs (newest first). ✓ marks complete authoritative snapshots eligible for reconciliation.'),
        '#header' => [$this->t('Run'), $this->t('Started'), $this->t('Provider'), $this->t('Trigger'), $this->t('Mode'), $this->t('Status'), $this->t('Fetched'), $this->t('New'), $this->t('Updated'), $this->t('Unchanged'), $this->t('Errors'), $this->t('Closed/expired'), $this->t('Duration')],
        '#rows' => $rows,
        '#empty' => $this->t('No synchronization runs yet.'),
        '#sticky' => TRUE,
      ],
      'pager' => ['#type' => 'pager'],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * Details of one run.
   */
  public function run(int $run_id): array {
    $run = $this->runs->load($run_id);
    if (!$run) {
      throw new NotFoundHttpException();
    }
    $rows = [];
    $labels = [
      'provider_id' => $this->t('Provider'),
      'trigger_type' => $this->t('Trigger'),
      'mode' => $this->t('Mode'),
      'status' => $this->t('Status'),
      'pages' => $this->t('Pages'),
      'fetched' => $this->t('Records fetched'),
      'queued' => $this->t('Queued'),
      'processed' => $this->t('Processed'),
      'created' => $this->t('Created'),
      'updated' => $this->t('Updated'),
      'unchanged' => $this->t('Unchanged'),
      'quarantined' => $this->t('Quarantined (invalid)'),
      'failed' => $this->t('Failed'),
      'duplicates' => $this->t('Duplicates'),
      'retried' => $this->t('Retries scheduled'),
      'closed' => $this->t('Closed by reconciliation'),
      'expired' => $this->t('Expired'),
      'http_status' => $this->t('Last HTTP status'),
      'response_time_ms' => $this->t('Average response time (ms)'),
    ];
    foreach ($labels as $key => $label) {
      $rows[] = [$label, $key === 'status' ? $this->statusLabel($run[$key]) : $run[$key]];
    }
    $rows[] = [$this->t('Started'), $this->dateFormatter->format((int) $run['started'], 'long')];
    $rows[] = [$this->t('Finished'), $run['finished'] ? $this->dateFormatter->format((int) $run['finished'], 'long') : '—'];
    $rows[] = [$this->t('Duration'), $this->formatDuration((int) $run['duration_ms'])];
    $rows[] = [$this->t('Complete snapshot'), $run['complete_snapshot'] ? $this->t('Yes') : $this->t('No')];
    $rows[] = [$this->t('Reconciled'), $run['reconciled'] ? $this->t('Yes') : $this->t('No')];
    $rows[] = [$this->t('Dry run'), $run['dry_run'] ? $this->t('Yes') : $this->t('No')];
    $rows[] = [$this->t('Notes / error'), $run['error'] ?: '—'];
    $errors = $this->quarantine->list(['provider_id' => $run['provider_id']], 25);
    $errors = array_filter($errors, fn($e) => (int) $e['run_id'] === $run_id);
    return [
      '#title' => $this->t('Synchronization run #@id', ['@id' => $run_id]),
      'summary' => ['#type' => 'table', '#caption' => $this->t('Run summary'), '#header' => [$this->t('Metric'), $this->t('Value')], '#rows' => $rows],
      'errors' => [
        '#type' => 'table',
        '#caption' => $this->t('Quarantined records from this run'),
        '#header' => [$this->t('External ID'), $this->t('Type'), $this->t('Reason')],
        '#rows' => array_map(fn($e) => [$e['external_id'] ?: '—', $e['type'], mb_strimwidth((string) $e['reason'], 0, 240, '…')], $errors),
        '#empty' => $this->t('None.'),
      ],
      'back' => ['#type' => 'link', '#title' => $this->t('Back to history'), '#url' => Url::fromRoute('hrflow_job_import.history')],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * Details of one quarantined record.
   */
  public function error(int $id): array {
    $row = $this->quarantine->load($id);
    if (!$row) {
      throw new NotFoundHttpException();
    }
    $payload = json_decode((string) $row['payload'], TRUE);
    return [
      '#title' => $this->t('Quarantined record @id', ['@id' => $id]),
      'meta' => [
        '#type' => 'table',
        '#header' => [$this->t('Field'), $this->t('Value')],
        '#rows' => [
        [$this->t('Provider'), $row['provider_id']],
        [$this->t('External ID'), $row['external_id'] ?: '—'],
        [$this->t('Type'), $row['type']],
        [$this->t('Status'), $row['status']],
        [$this->t('Run'), ['data' => ['#type' => 'link', '#title' => '#' . $row['run_id'], '#url' => Url::fromRoute('hrflow_job_import.history_run', ['run_id' => $row['run_id']])]]],
        [$this->t('Created'), $this->dateFormatter->format((int) $row['created'], 'long')],
        ],
      ],
      'reason' => ['#type' => 'details', '#title' => $this->t('Reasons'), '#open' => TRUE, 'text' => ['#type' => 'html_tag', '#tag' => 'pre', '#value' => htmlspecialchars((string) $row['reason'])]],
      'payload' => ['#type' => 'details', '#title' => $this->t('Redacted payload'), '#open' => TRUE, 'text' => ['#type' => 'html_tag', '#tag' => 'pre', '#value' => htmlspecialchars((string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))]],
      'back' => ['#type' => 'link', '#title' => $this->t('Back to errors'), '#url' => Url::fromRoute('hrflow_job_import.errors')],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * Human readable status.
   */
  private function statusLabel(string $status): string {
    return (string) match ($status) {
      'completed' => $this->t('Completed'),
      'completed_with_errors' => $this->t('Completed with errors'),
      'failed' => $this->t('Failed'),
      'queued' => $this->t('Processing queue'),
      'running' => $this->t('Fetching'),
      'finalizing' => $this->t('Finalizing'),
      'skipped' => $this->t('Skipped (already running)'),
      default => $status,
    };
  }

  /**
   * Formats milliseconds.
   */
  private function formatDuration(int $ms): string {
    return $ms < 1000 ? $ms . ' ms' : round($ms / 1000, 1) . ' s';
  }

}
