<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_reporting;

use Drupal\Core\Database\Statement\FetchAs;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\hrflow_job_core\Enum\JobStatus;
use Drupal\hrflow_job_import\Service\JobRetryManager;
use Drupal\hrflow_job_import\Service\JobSyncManager;
use Drupal\hrflow_job_import\Service\ProviderHealth;
use Drupal\hrflow_job_import\Service\SyncScheduler;

/**
 * Computes integration metrics from the database (never hardcoded).
 */
final class ReportBuilder {

  public function __construct(
    private readonly Connection $database,
    private readonly TimeInterface $time,
    private readonly ProviderHealth $health,
    private readonly JobSyncManager $syncManager,
    private readonly SyncScheduler $scheduler,
    private readonly JobRetryManager $retries,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Builds the full report.
   *
   * @param int $since
   *   Start of the reporting window (Unix time).
   * @param string|null $provider
   *   Optional provider ID filter.
   */
  public function build(int $since, ?string $provider = NULL): array {
    return [
      'window' => ['since' => $since, 'until' => $this->time->getCurrentTime(), 'provider' => $provider],
      'totals' => $this->totals($provider),
      'runs' => $this->runTotals($since, $provider),
      'by_provider' => $this->byProvider($since, $provider),
      'by_department' => $this->byTerm('field_department', $provider),
      'by_location' => $this->byTerm('field_state', $provider),
      'daily' => $this->daily($since, $provider),
      'queue' => ['depth' => $this->syncManager->queueDepth(), 'retry' => $this->retries->pendingCount()],
      'next_fetch' => $this->scheduler->nextRun('fetch'),
    ];
  }

  /**
   * Job counts by lifecycle status.
   */
  public function totals(?string $provider = NULL): array {
    $query = $this->database->select('node_field_data', 'n');
    $query->innerJoin('node__field_job_status', 's', 's.entity_id = n.nid');
    if ($provider) {
      $query->innerJoin('node__field_provider_id', 'p', 'p.entity_id = n.nid');
      $query->condition('p.field_provider_id_value', $provider);
    }
    $query->condition('n.type', 'job_listing');
    $query->addField('s', 'field_job_status_value', 'status');
    $query->addExpression('COUNT(*)', 'c');
    $counts = array_map('intval', $query->groupBy('s.field_job_status_value')->execute()->fetchAllKeyed());
    $active = 0;
    foreach (JobStatus::publicValues() as $status) {
      $active += $counts[$status] ?? 0;
    }
    $quarantine = $this->database->select('hrflow_job_quarantine', 'q')->condition('status', 'open')->condition('type', ['invalid', 'dead_letter'], 'IN');
    $duplicates = $this->database->select('hrflow_job_duplicate', 'd')->condition('status', 'pending');
    if ($provider) {
      $quarantine->condition('provider_id', $provider);
    }
    return [
      'total' => array_sum($counts),
      'active' => $active,
      'expired' => $counts['expired'] ?? 0,
      'closed' => $counts['closed'] ?? 0,
      'archived' => $counts['archived'] ?? 0,
      'failed_records' => (int) $quarantine->countQuery()->execute()->fetchField(),
      'duplicates' => (int) $duplicates->countQuery()->execute()->fetchField(),
    ];
  }

  /**
   * Aggregates over runs in the window.
   */
  public function runTotals(int $since, ?string $provider = NULL): array {
    $query = $this->database->select('hrflow_job_sync_run', 'r')->condition('started', $since, '>=')->condition('dry_run', 0);
    if ($provider) {
      $query->condition('provider_id', $provider);
    }
    foreach (['created', 'updated', 'unchanged', 'quarantined', 'failed', 'closed', 'expired', 'fetched'] as $col) {
      $query->addExpression("COALESCE(SUM($col), 0)", $col);
    }
    $query->addExpression('COUNT(*)', 'runs');
    $query->addExpression("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END)", 'failed_runs');
    $query->addExpression('COALESCE(AVG(NULLIF(response_time_ms, 0)), 0)', 'avg_response_ms');
    $query->addExpression('COALESCE(AVG(NULLIF(duration_ms, 0)), 0)', 'avg_duration_ms');
    return array_map(static fn($v) => (int) round((float) $v), (array) $query->execute()->fetchAssoc());
  }

  /**
   * Per-provider metrics including health and last successful sync.
   */
  public function byProvider(int $since, ?string $only = NULL): array {
    $providers = $this->entityTypeManager->getStorage('hrflow_job_provider')->loadMultiple();
    $active = $this->database->select('hrflow_job_identity', 'i')->fields('i', ['provider_id'])->condition('status', 'active')->groupBy('provider_id');
    $active->addExpression('COUNT(*)', 'c');
    $activeCounts = $active->execute()->fetchAllKeyed();
    $rows = [];
    foreach ($providers as $id => $provider) {
      if ($only && $only !== $id) {
        continue;
      }
      $health = $this->health->get($id);
      $runs = $this->runTotals($since, $id);
      $lastOk = $this->database->select('hrflow_job_sync_run', 'r')->fields('r', ['finished'])
        ->condition('provider_id', $id)->condition('status', ['completed', 'completed_with_errors'], 'IN')->condition('dry_run', 0)
        ->orderBy('run_id', 'DESC')->range(0, 1)->execute()->fetchField();
      $rows[$id] = [
        'id' => $id,
        'label' => (string) $provider->label(),
        'enabled' => $provider->status(),
        'active_jobs' => (int) ($activeCounts[$id] ?? 0),
        'health' => $health['status'],
        'last_success' => (int) $lastOk,
        'last_error' => $health['last_error'],
        'runs' => $runs['runs'],
        'failed_runs' => $runs['failed_runs'],
        'created' => $runs['created'],
        'updated' => $runs['updated'],
        'unchanged' => $runs['unchanged'],
        'quarantined' => $runs['quarantined'],
        'avg_response_ms' => $runs['avg_response_ms'],
        'avg_duration_ms' => $runs['avg_duration_ms'],
      ];
    }
    return $rows;
  }

  /**
   * Active jobs per term of a field (top 15).
   */
  public function byTerm(string $field, ?string $provider = NULL): array {
    $query = $this->database->select('node_field_data', 'n');
    $query->innerJoin('node__field_job_status', 's', 's.entity_id = n.nid');
    $query->innerJoin("node__$field", 'f', 'f.entity_id = n.nid');
    $query->innerJoin('taxonomy_term_field_data', 't', "t.tid = f.{$field}_target_id");
    if ($provider) {
      $query->innerJoin('node__field_provider_id', 'p', 'p.entity_id = n.nid');
      $query->condition('p.field_provider_id_value', $provider);
    }
    $query->condition('n.type', 'job_listing')->condition('n.status', 1)->condition('s.field_job_status_value', JobStatus::publicValues(), 'IN');
    $query->addField('t', 'name');
    $query->addExpression('COUNT(DISTINCT n.nid)', 'c');
    return array_map('intval', $query->groupBy('t.name')->orderBy('c', 'DESC')->range(0, 15)->execute()->fetchAllKeyed());
  }

  /**
   * Created/updated/failed per day in the window.
   */
  public function daily(int $since, ?string $provider = NULL): array {
    $query = $this->database->select('hrflow_job_sync_run', 'r')->condition('started', $since, '>=')->condition('dry_run', 0);
    if ($provider) {
      $query->condition('provider_id', $provider);
    }
    $query->addExpression("FROM_UNIXTIME(started, '%Y-%m-%d')", 'day');
    foreach (['created', 'updated', 'quarantined', 'failed'] as $col) {
      $query->addExpression("SUM($col)", $col);
    }
    $out = [];
    foreach ($query->groupBy('day')->orderBy('day')->execute()->fetchAll(FetchAs::Associative) as $row) {
      $out[$row['day']] = array_map('intval', array_diff_key($row, ['day' => 1]));
    }
    return $out;
  }

  /**
   * CSV lines for the per-provider report.
   *
   * @return \Generator<string>
   *   CSV lines.
   */
  public function csv(int $since, ?string $provider = NULL): \Generator {
    $out = fopen('php://temp', 'w+');
    $columns = ['id', 'label', 'enabled', 'active_jobs', 'health', 'last_success', 'runs', 'failed_runs', 'created', 'updated', 'unchanged', 'quarantined', 'avg_response_ms', 'avg_duration_ms'];
    fputcsv($out, $columns, ',', '"', '\\');
    foreach ($this->byProvider($since, $provider) as $row) {
      $row['last_success'] = $row['last_success'] ? gmdate('c', $row['last_success']) : '';
      $row['enabled'] = $row['enabled'] ? 'yes' : 'no';
      // Neutralize spreadsheet formula injection in text cells.
      $values = array_map(static fn($c) => is_string($c) && preg_match('/^[=+\-@]/', $c) ? "'" . $c : $c, array_map(fn($c) => $row[$c], $columns));
      fputcsv($out, $values, ',', '"', '\\');
    }
    rewind($out);
    while (($line = fgets($out)) !== FALSE) {
      yield $line;
    }
    fclose($out);
  }

}
