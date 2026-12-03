# Project status (work in progress)

## Done and verified locally (DDEV, Drupal 11.4.14, PHP 8.3)
- Drupal 11 codebase, DDEV (APFS volume), mock FastAPI service, Redis, SolrCloud.
- Fixtures for 10 fictional providers (121 records) + synthetic generator (1k–100k).
- Mock API: pagination styles, API key/OAuth/Basic auth, 401/403/429/500/503, invalid JSON, ETags (16 pytest tests pass).
- Modules: hrflow_job_core, hrflow_job_import, hrflow_job_search (+ hrflow_job_search_api), hrflow_job_api,
  hrflow_job_saved, hrflow_job_alert, hrflow_job_reporting, hrflow_job_dashboard, hrflow_site, hrflow_migrate_demo.
- Import pipeline: 116 jobs from 10 providers, idempotent re-import, updates, reconciliation with grace period,
  outage/empty/partial-snapshot safety, quarantine, retries/dead-letter, duplicate flagging.
- Views (20 displays), Search API (DB + Solr verified), facets, USWDS theme with 15 SDC components, JSON API + OpenAPI.
- Tests: PHPUnit 75 tests / 473 assertions pass (unit, kernel, functional); Playwright 91 pass (desktop+mobile, axe-core).
- Benchmarks: 10k import 143 s (~70 rec/s, 1 worker, 62 MB peak); 100k streaming validation peak 31.5 MB.
  100k concurrent-worker run was in progress (docs/benchmarks/).
- Config exported to config/sync (452 files, no secrets).

## Known issues / not done yet
- PHPStan level 5: 177 findings. Important: `private readonly` promoted properties in forms/plugins conflict with
  DependencySerializationTrait on PHP 8.3; `\PDO::FETCH_*` and `check_markup()` deprecations. Not yet fixed.
- phpcs: 0 errors, 14 warnings (line length / t() concatenation).
- Not yet created: IMPLEMENTATION_PLAN.md, AGENTS.md, docs/*.md set, README rewrite, GitHub Actions workflows,
  production Dockerfile, Helm chart, Terraform, ECS alternative, multisite setup, setup/backup/deploy scripts,
  fresh `site:install --existing-config` verification.
- SFTP provider remote mode is untested (local inbox mode tested).
