<?php

/**
 * @file
 * Import benchmark. Run inside DDEV:
 *
 *   ddev drush php:script scripts/benchmark/benchmark.php -- <count> [mode]
 *
 * mode: "full" (default) streams, queues and imports every record, then
 * re-imports to measure the unchanged path; "stream" only streams,
 * normalizes and validates (dry run) to measure bounded memory on very large
 * files. Records go to the isolated provider "perf_usajobs". Results are
 * appended to docs/benchmarks/results.jsonl.
 */

declare(strict_types=1);

use Drupal\hrflow_job_import\Entity\JobProviderConfig;

$count = (int) ($extra[0] ?? 1000);
$mode = $extra[1] ?? 'full';
$root = dirname(DRUPAL_ROOT);
$file = "$root/private/perf/usajobs-$count.json";
if (!is_readable($file)) {
  throw new RuntimeException("Missing $file. Run: python3 scripts/generate_jobs.py --count $count");
}

$storage = \Drupal::entityTypeManager()->getStorage('hrflow_job_provider');
if (!$storage->load('perf_usajobs')) {
  JobProviderConfig::create([
    'id' => 'perf_usajobs', 'label' => 'Performance test feed', 'plugin' => 'usajobs', 'status' => FALSE,
    'description' => 'Synthetic data for benchmarks only.', 'timezone' => 'UTC', 'grace_period_hours' => 24,
  ])->save();
}
\Drupal::configFactory()->getEditable('hrflow_job_import.settings')->set('max_records_per_run', 200000)->save();

$sync = \Drupal::service('hrflow_job_import.sync_manager');
$runs = \Drupal::service('hrflow_job_import.run_repository');
$adapter = \Drupal::service('plugin.manager.hrflow_job_provider')->createForProvider($storage->load('perf_usajobs'));
$queue = \Drupal::queue('hrflow_job_import', TRUE);
$worker = \Drupal::service('plugin.manager.queue_worker')->createInstance('hrflow_job_import');
$entityStorage = \Drupal::entityTypeManager()->getStorage('node');

$drain = static function () use ($queue, $worker, $entityStorage): int {
  $n = 0;
  while ($item = $queue->claimItem(300)) {
    $worker->processItem($item->data);
    $queue->deleteItem($item);
    if (++$n % 500 === 0) {
      // Long-running workers must release the entity static cache.
      $entityStorage->resetCache();
      \Drupal::service('hrflow_job_import.taxonomy_resolver')->reset();
      drupal_static_reset();
      gc_collect_cycles();
    }
  }
  return $n;
};

$measure = static function (string $label, callable $fn): array {
  memory_reset_peak_usage();
  $start = hrtime(TRUE);
  $result = $fn();
  return ['phase' => $label, 'seconds' => round((hrtime(TRUE) - $start) / 1e9, 2), 'peak_mb' => round(memory_get_peak_usage(TRUE) / 1048576, 1), 'result' => $result];
};

$results = ['count' => $count, 'mode' => $mode, 'php' => PHP_VERSION, 'date' => gmdate('c'), 'file_mb' => round(filesize($file) / 1048576, 1), 'phases' => []];

if ($mode === 'queue') {
  // Stream and queue only; drain with concurrent "drush queue:run" workers.
  $runId = $runs->create('perf_usajobs', 'benchmark', 'partial', FALSE);
  $results['run_id'] = $runId;
  $results['phases'][] = $measure('stream_and_queue', static fn() => $sync->processRecords($adapter, $adapter->readFile($file), $runId, FALSE));
}
elseif ($mode === 'stream') {
  $results['phases'][] = $measure('stream_normalize_validate', static function () use ($sync, $adapter, $file) {
    $classification = [];
    return $sync->processRecords($adapter, $adapter->readFile($file), 0, TRUE, $classification);
  });
}
else {
  foreach (['initial', 'reimport_unchanged'] as $pass) {
    $runId = $runs->create('perf_usajobs', 'benchmark', 'partial', FALSE);
    $results['phases'][] = $measure("$pass:stream_and_queue", static fn() => $sync->processRecords($adapter, $adapter->readFile($file), $runId, FALSE));
    $results['phases'][] = $measure("$pass:import_queue", $drain);
    $run = $runs->load($runId);
    $results['phases'][count($results['phases']) - 1]['run'] = array_intersect_key($run, array_flip(['created', 'updated', 'unchanged', 'failed', 'quarantined']));
  }
  $results['nodes_for_provider'] = (int) \Drupal::database()->select('hrflow_job_identity', 'i')->condition('provider_id', 'perf_usajobs')->countQuery()->execute()->fetchField();
  $results['duplicate_identities'] = (int) \Drupal::database()->query("SELECT COUNT(*) FROM (SELECT external_id FROM {hrflow_job_identity} WHERE provider_id = 'perf_usajobs' GROUP BY external_id HAVING COUNT(*) > 1) d")->fetchField();
}
foreach ($results['phases'] as &$phase) {
  $records = is_array($phase['result']) ? ($phase['result']['fetched'] ?? 0) : (int) $phase['result'];
  $phase['records_per_second'] = $phase['seconds'] > 0 ? (int) round($records / $phase['seconds']) : NULL;
}
unset($phase);

@mkdir("$root/docs/benchmarks", 0775, TRUE);
file_put_contents("$root/docs/benchmarks/results.jsonl", json_encode($results, JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND);
echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
