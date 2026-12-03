# Database design

Besides Drupal's entity tables, `hrflow_job_import` defines six tables (`hook_schema()`).

```mermaid
erDiagram
  node_field_data ||--o| hrflow_job_identity : "nid"
  hrflow_job_sync_run ||--o{ hrflow_job_identity : "last_run_id"
  hrflow_job_sync_run ||--o{ hrflow_job_quarantine : "run_id"
  hrflow_job_sync_run ||--o{ hrflow_job_retry : "run_id"
  node_field_data ||--o{ hrflow_job_duplicate : "nid / duplicate_nid"
  users_field_data ||--o{ hrflow_saved_job : "uid"
  node_field_data ||--o{ hrflow_saved_job : "nid"
  users_field_data ||--o{ hrflow_job_alert : "uid"
  hrflow_job_identity {
    serial id PK
    varchar provider_id "UNIQUE with external_id"
    varchar external_id
    int nid
    char checksum
    char apply_url_hash
    char org_requisition_key
    varchar status
    int last_seen
    int last_run_id
    int missing_since
  }
  hrflow_job_sync_run {
    serial run_id PK
    varchar provider_id
    varchar status
    varchar mode
    tinyint complete_snapshot
    int fetched_created_updated_unchanged
  }
  hrflow_job_quarantine {
    serial id PK
    varchar type "invalid|dead_letter|fetch_error"
    text reason
    mediumtext payload "redacted"
  }
  hrflow_job_retry {
    serial id PK
    blob data
    int attempts
    int available_at
  }
  hrflow_job_duplicate {
    serial id PK
    int nid
    int duplicate_nid
    varchar reason
    varchar status
  }
  hrflow_job_audit {
    serial id PK
    varchar action
    text message
  }
```

| Table | Purpose | Key indexes |
| --- | --- | --- |
| hrflow_job_identity | Feed identity → node; duplicate prevention; reconciliation state | UNIQUE (provider_id, external_id); nid; apply_url_hash; org_requisition_key; (provider_id, last_run_id) |
| hrflow_job_sync_run | One row per run with atomic counters | (provider_id, started); status |
| hrflow_job_quarantine | Invalid records, dead letters, fetch errors | (status, created); provider_id; run_id |
| hrflow_job_retry | Exponential backoff queue | available_at |
| hrflow_job_duplicate | Potential duplicates for review | UNIQUE (nid, duplicate_nid, reason) |
| hrflow_job_audit | Audit trail (redacted) | timestamp; action; provider_id |
| hrflow_saved_job | Saved jobs | UNIQUE (uid, nid) |
| hrflow_job_alert | Alert subscriptions | uid; (status, frequency) |

Counters are updated with `SET col = col + :n` so concurrent workers never lose increments;
run finalization uses a conditional status transition so only one worker finalizes a run.
Retention is enforced weekly (`retention.*` settings).
