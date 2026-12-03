# AGENTS.md – working on HRFlow Career Connect

Guidance for people and coding agents contributing to this repository.

## Architecture
Provider adapters (`hrflow_job_import/src/Plugin/JobProvider`) fetch or read feeds and map raw
records; `JobNormalizer` produces the canonical model (`schema/canonical-job.schema.json`);
`JobValidator` sends bad records to quarantine; valid records are queued; `JobImportWorker` calls
`JobImporter`, which upserts Job Listing nodes under a Lock API lock inside a transaction, backed by
the unique `(provider_id, external_id)` key on `hrflow_job_identity`. `JobSyncManager` finalizes
runs (reconciliation of complete snapshots, expiration, events). Public pages never call providers:
they read nodes through Drupal Views, Search API and `/api/v1`. See `docs/architecture.md`.

## Modules
| Module | Responsibility |
| --- | --- |
| hrflow_job_core | Content type, fields, vocabularies, roles, canonical term registry |
| hrflow_job_import | Providers, pipeline, queue, retries, reconciliation, admin UI, Drush |
| hrflow_job_search | Views + custom Views plugins, browse pages, autocomplete, JobPosting JSON-LD |
| hrflow_job_search_api | Search API servers/index, faceted search View |
| hrflow_job_api | `/api/v1` JSON API, OpenAPI, rate limiting |
| hrflow_job_saved, hrflow_job_alert | Job seeker features |
| hrflow_job_reporting, hrflow_job_dashboard | Metrics, reports, dashboard |
| hrflow_site | Pages, Layout Builder homepage, menus, block placements, demo content |
| hrflow_migrate_demo | Isolated Migrate Plus and Feeds demonstrations |

## Coding standards
- Drupal coding standards (`phpcs.xml.dist`) and PHPStan level 5 (`phpstan.neon.dist`, baseline
  for known type-inference notes only — do not add new entries).
- `declare(strict_types=1)`; dependency injection; no `\Drupal::` in classes except Batch callbacks.
- Classes Drupal serializes (forms, plugins, controllers, list builders) use `protected`
  non-readonly injected properties (DependencySerializationTrait, PHP 8.3).
- OOP hooks with `#[Hook]` in `src/Hook`; install hooks stay procedural.
- Never commit secrets: configuration stores references (`env:NAME`, `key:id`) only.
- All outbound requests go through `UrlPolicy`; never disable TLS verification.
- External HTML goes through `HtmlSanitizer` and the `job_restricted_html` text format.

## Commands
```bash
ddev start && scripts/setup.sh                 # fresh install (replaces the local database)
ddev drush hrflow:jobs:sync --process          # synchronize all providers and import
ddev drush hrflow:jobs:status                  # provider health and queue depth
ddev drush cex -y                              # export config after UI changes
ddev exec vendor/bin/phpunit -c phpunit.xml.dist
ddev exec vendor/bin/phpcs && ddev exec vendor/bin/phpstan analyse
.venv/bin/python -m pytest mock-api/tests
(cd tests/playwright && npx playwright test)
(cd web/themes/custom/hrflow_uswds && npm run build)
```

## Testing requirements
- New services: unit tests. Pipeline behaviour: kernel tests with Guzzle `MockHandler`.
- Access or UI changes: functional tests (permission matrix in `PortalFunctionalTest`).
- Frontend changes: Playwright + axe-core must stay green on desktop and mobile.
- Report only results you actually ran; record numbers in `PROJECT_STATUS.md`.
