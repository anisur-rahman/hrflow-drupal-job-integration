# HRFlow Career Connect

**An enterprise Drupal 11 platform that aggregates job listings from ten third-party recruitment
systems into one searchable, accessible career portal.**

Jobs arrive through REST APIs, SFTP, Amazon S3 and a legacy CSV export. They are validated against
JSON Schema, normalized, de-duplicated, imported through the Queue API, and published with Drupal
Views, Search API/Solr and a JSON API. Visitors never trigger provider calls: everything is served from
Drupal's own data.

> All organizations, people, jobs and URLs in this repository are **fictional**. Provider adapters are
> written against simulated fixtures, not real provider contracts. This is not an official government website.

![Homepage](docs/screenshots/chromium-desktop/home.png)

## Features
- **10 provider adapters** (Drupal plugins): USAJOBS-, Workday-, Greenhouse-, Lever-, Oracle Taleo-style
  APIs, internal HR API, SharePoint Online (Microsoft Graph), agency SFTP JSON, AWS S3 JSON, legacy CSV.
- **Mock recruitment API** (FastAPI): per-provider pagination, API key / OAuth 2.0 / Basic auth,
  401/403/429/500/503, invalid JSON, outages, delays, ETags, incremental sync, Swagger.
- **Import pipeline**: streaming JSON (constant memory), JSON Schema + business validation, date/salary/
  location/HTML normalization, canonical taxonomy resolution, SHA-256 change detection, Queue API workers,
  Lock API + transactional upserts + unique identity key, exponential-backoff retries, dead letters,
  quarantine, cross-provider duplicate review.
- **Safe lifecycle**: expiration in the provider's time zone; reconciliation only after complete,
  trusted snapshots plus a grace period and a missing-ratio circuit breaker. Outages never remove jobs.
- **Drupal Views** (20 displays: search, featured, latest, remote, hybrid, federal, IT, Drupal, AI/ML,
  cybersecurity, DevOps, by department/organization/location, related jobs, REST export, RSS) with
  custom Views plugins (keyword with synonyms, normalized salary range, active job, canonical term keys,
  active-filter chips).
- **Search API** on database or **Apache Solr**, Facets 3 + Better Exposed Filters, relevance ranking, autocomplete.
- **USWDS 3 theme** with 15 Single Directory Components, Layout Builder homepage, Paragraph pages,
  JobPosting JSON-LD, WCAG 2.2 AA-oriented design.
- **Admin**: dashboard with live metrics and accessible charts, provider management (credentials as
  references), test connection, manual sync/dry run, JSON/CSV upload with mapping preview and Batch API
  import, history, errors, duplicates, queue, settings, CSV reports, audit log.
- **Job seekers**: saved jobs, daily/weekly job alerts (Mail API), token unsubscribe.
- **API**: `/api/v1/jobs`, `/jobs/{id}`, `/jobs/stats`, `/departments`, `/organizations`, `/locations`, OpenAPI 3.
- **Multisite**: Federal and Commercial portals with isolated data, providers, caches and search.
- **Delivery**: production Docker images, Helm chart (web, workers, CronJobs, deploy Job, HPA),
  Terraform (EKS, RDS, ElastiCache, EFS, S3, ECR, Secrets Manager, CloudFront, WAF, Route 53,
  GitHub OIDC), ECS alternative, GitHub Actions CI/E2E/security/deploy.

## Architecture
```mermaid
flowchart LR
  P[10 recruitment systems] -->|HTTPS · SFTP · S3| A[Provider plugins]
  A --> N[Normalize] --> V[Validate] -->|valid| Q[(Queue)] --> W[Workers] --> I[Idempotent importer]
  V -->|invalid| X[(Quarantine)]
  I --> D[(Drupal: nodes + taxonomy)]
  D --> VW[Views] & S[Search API / Solr] & API[/api/v1/] --> UI[USWDS portal]
  D --> AD[Dashboard · reports]
```
Details: [docs/architecture.md](docs/architecture.md).

## Technology
Drupal 11.4 · PHP 8.3 · MySQL 8 · Drush 13 · Redis · Apache Solr 9 · Search API · Facets 3 ·
Better Exposed Filters · Paragraphs · Layout Builder · Migrate Plus · Feeds · USWDS 3 · Twig/SDC ·
Sass · Python/FastAPI · PHPUnit 11 · Playwright + axe-core · Docker · DDEV · Helm · Terraform ·
GitHub Actions · AWS (EKS, RDS, ElastiCache, EFS, S3, CloudFront, WAF).

## Quick start
Requires Docker and [DDEV](https://ddev.com) on an APFS/ext4 filesystem (not exFAT).
```bash
git clone https://github.com/anisur-rahman/hrflow-drupal-job-integration.git
cd hrflow-drupal-job-integration
scripts/setup.sh                     # installs from config/sync, seeds demo content, imports 116 jobs
open https://hrflow-career-connect.ddev.site
```
Local-only demo accounts: `admin/admin`, `jobseeker/demo-jobseeker`, `operator/demo-operator`,
`integrationadmin/demo-integrationadmin`, `hrmanager/demo-hrmanager`, `editor/demo-editor`,
`auditor/demo-auditor`. More: [docs/installation.md](docs/installation.md).

## Common commands
```bash
ddev drush hrflow:jobs:sync --process            # sync all providers and import
ddev drush hrflow:jobs:sync --source=usajobs --dry-run --format=table
ddev drush hrflow:jobs:status
ddev drush hrflow:jobs:expire | retry-failed | reconcile --fetch | validate --source=X --file=F | report --days=7
ddev drush queue:run hrflow_job_import
```

## API examples
```bash
curl "https://hrflow-career-connect.ddev.site/api/v1/jobs?keyword=drupal&remote=1&salary_min=120000&sort=salary"
curl "https://hrflow-career-connect.ddev.site/api/v1/jobs/stats"
curl "https://hrflow-career-connect.ddev.site/api/v1/openapi.json"
```

## Screenshots
Captured with Playwright from the running site (`tests/playwright/tests/*screenshots.spec.ts`).

| Search with filters | Job details |
| --- | --- |
| ![Search](docs/screenshots/chromium-desktop/search-jobs.png) | ![Job](docs/screenshots/chromium-desktop/job-details.png) |
| **Integration dashboard** | **Mobile search** |
| ![Dashboard](docs/screenshots/chromium-desktop/admin-dashboard.png) | ![Mobile](docs/screenshots/chromium-mobile/search-jobs.png) |

## Tests (latest local run, 2026-12-03)
GitHub Actions: CI, End-to-end and accessibility (DDEV + Playwright), Security scans and Container images all pass on `main`.

| Suite | Result |
| --- | --- |
| PHPUnit unit / kernel / functional | 75 tests, 473 assertions — pass |
| Playwright E2E + axe-core (desktop + mobile) | 91 pass, 3 skipped by design |
| Mock API pytest | 16 pass |
| phpcs (Drupal, DrupalPractice) | 0 errors, 14 warnings |
| PHPStan level 5 | no errors (baseline of 45 type-inference notes) |

```bash
ddev exec vendor/bin/phpunit -c phpunit.xml.dist
(cd tests/playwright && npm ci && npx playwright test)
.venv/bin/python -m pytest mock-api/tests
```
Benchmarks (measured, not projected): 10,000 jobs imported in 143 s on one worker; 100,000 jobs in
801 s with four concurrent workers and zero duplicates; streaming 100,000 records peaks at 31.5 MB.
See [docs/performance.md](docs/performance.md).

## Deployment
Production images: `infrastructure/docker/Dockerfile` (targets `app`, `web`). Kubernetes:
`infrastructure/helm/hrflow`. Infrastructure: `infrastructure/terraform`. The deploy workflow only runs
on manual dispatch through a protected GitHub environment; nothing creates AWS resources automatically.
See [docs/aws-deployment.md](docs/aws-deployment.md) and [docs/backup-rollback.md](docs/backup-rollback.md).

## Known limitations
- Provider adapters use simulated contracts; real integrations need verified API mappings, credentials and approval.
- The SFTP adapter's remote mode (phpseclib, host-key verification) is implemented but only the local inbox mode was exercised.
- Helm and Terraform are validated (lint/validate) but have not been applied to a real AWS account.
- Trivy SARIF uploads to GitHub code scanning need GitHub Advanced Security on private repositories (the scans still run).
- Listing response times were measured with 116 jobs, not with 100,000.
- Formal WCAG conformance requires the manual procedure in [docs/accessibility.md](docs/accessibility.md).

## Documentation
[Architecture](docs/architecture.md) · [Installation](docs/installation.md) · [Development](docs/development-guide.md) ·
[API integration](docs/api-integration.md) · [Provider adapters](docs/provider-adapters.md) ·
[Field mapping](docs/json-field-mapping.md) · [Database](docs/database-design.md) · [Content model](docs/content-model.md) ·
[Views](docs/views-configuration.md) · [Search](docs/search-api-solr.md) · [Theme](docs/uswds-theme.md) ·
[Queue](docs/queue-processing.md) · [Synchronization](docs/synchronization.md) · [Cron](docs/cron-configuration.md) ·
[Security](docs/security.md) · [Accessibility](docs/accessibility.md) · [Testing](docs/testing.md) ·
[Performance](docs/performance.md) · [Multisite](docs/multisite.md) · [AWS](docs/aws-deployment.md) ·
[Troubleshooting](docs/troubleshooting.md) · [Backup & rollback](docs/backup-rollback.md) · [Interview guide](docs/interview-guide.md)

Project plan and status: [IMPLEMENTATION_PLAN.md](IMPLEMENTATION_PLAN.md) · [PROJECT_STATUS.md](PROJECT_STATUS.md) · [AGENTS.md](AGENTS.md)
