# Backup, deployment and rollback

## Environments
| Environment | Purpose | How |
| --- | --- | --- |
| Local | Development | DDEV, `scripts/setup.sh` |
| Development | Shared integration with mock providers | Helm release `hrflow-dev`, `HRFLOW_ALLOWED_PROVIDER_HOSTS` = mock |
| Testing | CI and QA | GitHub Actions (PHPUnit, Playwright in DDEV) |
| Staging | Production-like, real provider sandboxes | Helm release `hrflow-staging`, copy of anonymized prod data |
| Production | Live | Helm release `hrflow`, manual approval |

## Backups
| What | Local | AWS |
| --- | --- | --- |
| Database | `scripts/backup.sh` (`ddev export-db`) | RDS automated backups (14 days, PITR) + manual snapshot before each release |
| Files | `scripts/backup.sh` (tar of files + private) | AWS Backup for EFS |
| Feeds/archives | – | S3 versioning |
| Configuration | `config/sync` in Git; `backup.sh` exports active config too | Git |

## Release procedure
1. Merge to `main` after CI, E2E and security scans pass.
2. Take an RDS snapshot (`aws rds create-db-snapshot ...`).
3. Run **Deploy**: images built and pushed; Helm pre-upgrade Job runs `drush deploy` once:
   maintenance-safe database updates → configuration import → cache rebuild → deploy hooks;
   then the search index is updated (`drush search-api:index`).
4. Rolling update of web/worker pods; `--atomic` rolls back the release if pods fail.
5. Smoke tests: `/healthz`, `/`, `/careers/jobs`, `/api/v1/jobs/stats`, an admin login, `drush hrflow:jobs:status`.

## Rollback
- **Code only, no schema/config change:** `helm rollback hrflow <previous revision>`.
- **Configuration change:** revert the commit and redeploy (config import applies the previous config).
- **Database update ran:** restore the pre-release RDS snapshot (or PITR) *and* roll back the code.

**Why `git revert` alone is not enough:** Drupal update hooks (`hook_update_N`, post-updates,
entity schema changes, config imports that add/remove fields) change the database. Old code against
a new schema can fail or lose data, and Drupal does not run "down" migrations. Restoring the
database snapshot taken before the release is the only reliable way to return to the previous state;
coordinate it with the code rollback and accept loss of writes made after the snapshot (imports can
be replayed by running a full sync).

## Search rebuild
`drush search-api:reset-tracker hrflow_jobs && drush search-api:index` (Solr: re-upload the configset first if the schema changed).

## Disaster recovery
| Scenario | Recovery |
| --- | --- |
| Pod / node failure | Kubernetes reschedules; PDB keeps ≥1 web pod |
| AZ failure | Multi-AZ RDS/Redis failover; EKS nodes in 3 AZs; EFS regional |
| Data corruption | RDS PITR to before the event; EFS restore from AWS Backup |
| Region failure | Restore latest RDS snapshot + EFS backup in a second region with the same Terraform; jobs re-imported from providers |
| Provider outage | Site keeps serving existing jobs; sync resumes automatically |
Targets (proposed, not tested): RPO ≤ 15 min (PITR), RTO ≤ 4 h for a regional restore.
