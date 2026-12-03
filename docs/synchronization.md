# Synchronization

```mermaid
flowchart TD
  A[Load provider config] --> B[Acquire sync lock]
  B --> C[Create run record]
  C --> D[Authenticate]
  D --> E[Fetch pages / stream file]
  E -->|HTTP error, invalid JSON, page limit| F[Run failed or incomplete<br/>no reconciliation]
  E --> G[Normalize each record]
  G --> H[Validate: JSON Schema + rules]
  H -->|invalid| QU[Quarantine]
  H --> I[Checksum + in-feed dedupe + mark seen]
  I --> J[Queue]
  J --> K[Workers: create / update / skip unchanged]
  K --> L{All items processed?}
  L --> M{Complete trusted full snapshot?}
  M -->|yes| N[Reconcile: flag missing → close after grace period<br/>abort if missing ratio too high]
  M -->|no| O[Skip reconciliation]
  N & O --> P[Expire past closing dates]
  P --> R[Report, audit log, cache tag invalidation, failure email]
```

## Safety rules
| Situation | Result |
| --- | --- |
| HTTP 5xx / 429 / timeout / 401 / 403 | Run `failed`; jobs untouched; retry scheduled with backoff |
| Invalid JSON or wrong envelope | Run `failed`; jobs untouched |
| Page *n* fails after earlier pages | Earlier records imported; run not a complete snapshot → no reconciliation |
| More pages than `max_pages` | Not complete → no reconciliation |
| Empty or tiny snapshot | Reconciliation aborted (`reconciliation_min_records`) |
| > 50% of active jobs missing | Reconciliation aborted and audited (`reconciliation_max_missing_ratio`) |
| > 50% of records invalid | Snapshot not trusted (`invalid_ratio_abort_threshold`) |
| 304 Not Modified | Nothing to do; no reconciliation |
| Missing from a complete snapshot | `missing_since` set; closed only after the provider grace period (default 24 h) |
| Reappears later | Re-opened (published) automatically |
| Manual upload | Never reconciles (a file is not an authoritative snapshot) |

All of these are covered by kernel tests in `ImportPipelineTest` and were exercised against the mock API.

## Incremental sync
Providers that support it (`usajobs`, `internal_hr`) request `updated_since` = start of the last
successful run (State API checkpoint). Incremental runs never reconcile; the scheduler forces a
full snapshot every 6 hours.

## Drush
| Command | Example |
| --- | --- |
| `hrflow:jobs:sync` | `drush hrflow:jobs:sync --process` |
| | `drush hrflow:jobs:sync --source=usajobs` (provider ID or adapter ID) |
| | `drush hrflow:jobs:sync --dry-run --format=table` |
| | `drush hrflow:jobs:sync --source=internal_hr --mode=incremental` |
| `hrflow:jobs:expire` | `drush hrflow:jobs:expire --source=workday_hrflow` |
| `hrflow:jobs:status` | `drush hrflow:jobs:status` |
| `hrflow:jobs:retry-failed` | `drush hrflow:jobs:retry-failed --process` |
| `hrflow:jobs:reconcile` | `drush hrflow:jobs:reconcile --fetch` |
| `hrflow:jobs:validate` | `drush hrflow:jobs:validate --source=usajobs_federal --file=data/invalid-jobs.json` |
| `hrflow:jobs:report` | `drush hrflow:jobs:report --days=7 --format=csv` |
| `hrflow:jobs:seed-terms` | create canonical taxonomy terms |
| `hrflow:jobs:cron` | run the integration scheduler once |
| `hrflow:alerts:send` | `drush hrflow:alerts:send --dry-run` |
| `hrflow:site:seed` | `drush hrflow:site:seed --users` (local only) |
