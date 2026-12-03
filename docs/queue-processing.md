# Queue processing

```mermaid
sequenceDiagram
  participant S as JobSyncManager
  participant Q as Queue hrflow_job_import
  participant W as JobImportWorker (N in parallel)
  participant I as JobImporter
  participant DB as MySQL
  participant R as JobRetryManager
  S->>Q: createItem({run_id, provider_id, canonical job})
  W->>Q: claimItem (lease)
  W->>I: import(job)
  I->>I: Lock API acquire hrflow_job:{provider,external_id}
  I->>DB: BEGIN; find identity; create/update node; insert/update identity; COMMIT
  alt unique key violation (lost race)
    DB-->>I: IntegrityConstraintViolation
    I->>DB: ROLLBACK
    I-->>W: TransientImportException
    W->>R: scheduleRetry (backoff 60s·2^(n-1) + jitter)
  else success
    I-->>W: created / updated / unchanged
    W->>S: recordProcessed (atomic counters)
  end
  R->>Q: releaseDue() on cron
  Note over R: after max_retries → dead letter in quarantine
  S->>S: processed == queued → finalizeRun (once, guarded transition)
```

| Feature | Implementation |
| --- | --- |
| Batch size | `batch_size` (Batch API uploads); workers process one item per claim |
| Concurrency | Any number of `drush queue:run` workers / Kubernetes worker replicas |
| Leases | Database queue `expire`; items from crashed workers return to the queue |
| Retries | `hrflow_job_retry` with exponential backoff and jitter; `Retry-After` respected for fetches |
| Dead letters | `hrflow_job_quarantine` type `dead_letter`; retry from `/admin/hrflow/jobs/errors` or `drush hrflow:jobs:retry-failed` |
| Monitoring | `/admin/hrflow/jobs/queue`, dashboard queue depth, `drush hrflow:jobs:status` |
| Bounded memory | JSON streamed with json-machine; uploads split into NDJSON and processed by byte offset in Batch API steps; workers reset entity caches |

Measured: 100,000 queued items drained by 4 concurrent workers in 801 s with 0 failures,
0 retries needed and 0 duplicate identities (see [performance.md](performance.md)).
