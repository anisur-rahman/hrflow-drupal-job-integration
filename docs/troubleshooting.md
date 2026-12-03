# Troubleshooting

| Symptom | Cause / fix |
| --- | --- |
| `ddev start` fails with `failed to xattr ... ._Dockerfile` | Project is on exFAT. Move it to APFS (see installation.md). |
| Site shows modules enabled that you just reinstalled away | Redis kept cache across `site:install`. Run `ddev redis-cli FLUSHALL && ddev drush cr` (setup.sh does this). |
| `autoload_runtime.php` missing | `symfony/runtime` Composer plugin must be allowed (`composer.json` allow-plugins). |
| Provider run `failed` with "not in the approved provider allowlist" | Add the host to `HRFLOW_ALLOWED_PROVIDER_HOSTS`. |
| "Credential reference … is not available" | The referenced env var/Key is missing in this environment. |
| Every run says "Provider reported no changes (HTTP 304)" | Only cron runs are conditional; run manually: `drush hrflow:jobs:sync --source=X --mode=full`. |
| Jobs not appearing after sync | Queue not processed: `drush queue:run hrflow_job_import` or add `--process`. |
| Run stuck in "Processing queue" | `drush hrflow:jobs:cron` (finalizes runs) or check workers; see `/admin/hrflow/jobs/queue`. |
| Jobs not closed although removed upstream | By design until a complete snapshot + grace period; check run "Complete snapshot" and audit log for "Reconciliation aborted". |
| Search page shows stale/no results after backend switch | `drush search-api:index`, then `drush cr` (anonymous page cache). |
| Solr unavailable | Unset `HRFLOW_SEARCH_BACKEND` to fall back to the database server; `drush solr-upload-conf hrflow_solr --numShards=1` after Solr starts. |
| Contextual page `/careers/department/x` 404 | Slug must match the term name with spaces as dashes. |
| Emails not received locally | They are captured by Mailpit (port 8026), by design. |
| Functional tests: "schema errors" | New Views/config options need schema in `hrflow_job_search.schema.yml`. |
| Playwright can't check USWDS checkboxes | USWDS hides native inputs; click the label. |
| Mock API change not picked up | DDEV mounts `mock-api/app.py`; `docker restart ddev-hrflow-career-connect-mockapi`. |
