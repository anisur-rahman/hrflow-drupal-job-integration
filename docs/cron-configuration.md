# Cron configuration

`hook_cron` runs `SyncScheduler`, which executes each task when its interval has elapsed
(`hrflow_job_import.settings:schedules`, editable at `/admin/hrflow/jobs/settings`).

| Task | Default | What it does |
| --- | --- | --- |
| fetch | 15 min | Sync providers whose own `sync_interval` elapsed and whose backoff `next_attempt` has passed |
| queue | 5 min | Release due retries; finalize runs whose items are processed (queue items themselves are processed by cron's queue runner and by workers) |
| expire | 1 hour | Unpublish jobs past their closing time |
| reconcile | 6 hours | Force full snapshots of every provider (reconciliation happens on completion) |
| report | 1 day | Daily synchronization report email (`hrflow_job_reporting`) |
| cleanup | 7 days | Apply retention to runs, audit log and resolved quarantine entries |

Job alerts are sent from cron (`hrflow_job_alert`); daily and weekly subscriptions are due after
24 h / 7 days.

## Overlap protection
- Per-provider persistent lock `hrflow_sync:{provider}` (runs while locked are recorded as `skipped`).
- Kubernetes CronJobs use `concurrencyPolicy: Forbid`.

## Where cron runs
| Environment | Mechanism |
| --- | --- |
| DDEV | `ddev drush cron` or `ddev drush hrflow:jobs:cron`; workers via `ddev drush queue:run hrflow_job_import` |
| Kubernetes | CronJob `scheduler` (`drush hrflow:jobs:cron`, every 5 min), CronJob `drupal-cron` (`drush cron`, every 15 min), worker Deployment |
| ECS | EventBridge Scheduler RunTask (see `infrastructure/ecs/README.md`) |
| Multisite | one schedule per site: `drush -l https://federal.example cron` |

Disable `automated_cron` in production so web requests never run cron.
