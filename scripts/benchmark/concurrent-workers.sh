#!/usr/bin/env bash
# Queue a large feed, then drain it with N concurrent queue workers.
# Usage: scripts/benchmark/concurrent-workers.sh <count> <workers>
set -euo pipefail
cd "$(dirname "$0")/../.."
COUNT=${1:-100000}
WORKERS=${2:-4}
LOG=docs/benchmarks/concurrent-$COUNT-$WORKERS.log
mkdir -p docs/benchmarks
echo "Queueing $COUNT records..." | tee "$LOG"
ddev drush php:script scripts/benchmark/benchmark.php -- "$COUNT" queue | tee -a "$LOG"
start=$(date +%s)
for i in $(seq 1 "$WORKERS"); do
  ddev drush queue:run hrflow_job_import --time-limit=7200 > "/tmp/hrflow-worker-$i.log" 2>&1 &
done
wait
end=$(date +%s)
echo "Drained with $WORKERS workers in $((end - start)) s" | tee -a "$LOG"
ddev drush sqlq "SELECT COUNT(*) AS identities, COUNT(DISTINCT external_id) AS distinct_ids FROM hrflow_job_identity WHERE provider_id='perf_usajobs'" | tee -a "$LOG"
ddev drush sqlq "SELECT created, updated, unchanged, failed, retried, processed, queued FROM hrflow_job_sync_run ORDER BY run_id DESC LIMIT 1" | tee -a "$LOG"
