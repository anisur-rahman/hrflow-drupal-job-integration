<div align="center">

# HRFlow Career Connect

**HRFlow Career Connect is a Drupal 11 career portal that pulls job listings from ten recruitment systems, cleans them, removes duplicates and keeps them current, so job seekers can search every opening in one fast, accessible place.**

![Drupal](https://img.shields.io/badge/Drupal-11.4-0678BE?logo=drupal&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-8.0-4479A1?logo=mysql&logoColor=white)
![Solr](https://img.shields.io/badge/Apache%20Solr-9-D9411E?logo=apachesolr&logoColor=white)
![USWDS](https://img.shields.io/badge/USWDS-3.13-162E51)
![Tests](https://img.shields.io/badge/tests-PHPUnit%20%7C%20Playwright%20%7C%20axe-success)
![DDEV](https://img.shields.io/badge/local-DDEV-02A8E2)

[About](#about-the-project) ·
[Features](#key-features) ·
[Screenshots](#screenshots) ·
[How it works](#how-it-works) ·
[Getting started](#getting-started-step-by-step) ·
[Project structure](#project-structure) ·
[Commands](#everyday-commands) ·
[API](#public-api) ·
[Testing](#testing-and-quality) ·
[Deployment](#deployment) ·
[Documentation](#documentation) ·
[Limitations](#known-limitations)

<img src="docs/screenshots/frontend/01-home.png" alt="HRFlow Career Connect homepage" width="900">

</div>

---

## About the project

Large organizations publish job openings in many places at once: a federal hiring site, a commercial
applicant-tracking system, an agency's SFTP drop, a nightly CSV export, a SharePoint list. Job seekers
have to search every one of them.

**HRFlow Career Connect brings them together.** It automatically collects job listings from
**ten recruitment systems**, checks and cleans the data, removes duplicates, keeps every job up to date,
and publishes everything on one fast, accessible, searchable website. Applicants click **Apply now** and
finish their application on the employer's original site — HRFlow never collects applications.

Under the hood it is a complete enterprise Drupal 11 reference project: custom modules, provider
plugins, Queue API workers, Drupal Views, Search API with Solr, a USWDS theme, a JSON API,
automated tests, Docker, Kubernetes (Helm), Terraform and GitHub Actions.

> **Demo data only.** Every organization, job and URL is fictional, and the recruitment systems are
> simulated by a bundled mock API. This is not an official government website.

## Key features

| For job seekers | For administrators | For developers |
| --- | --- | --- |
| Keyword search with autocomplete and synonyms | Live integration dashboard with charts | 10 provider adapters as Drupal plugins |
| Filters: location, salary (normalized across hourly/annual and currencies), type, arrangement, clearance, skills, dates, source | Add/edit/enable providers; credentials stored as references only | Streaming JSON import with constant memory |
| 20 browse pages: remote, hybrid, federal, IT, Drupal, AI/ML, cybersecurity, DevOps, by department/organization/location | Test connection, manual sync, dry run | JSON Schema validation and normalization |
| Faceted relevance search (Search API + Solr) | Upload JSON/CSV with mapping preview and Batch API import | Queue API workers, Lock API, unique identity key — zero duplicates |
| Job details with JobPosting structured data | History, errors/quarantine with retry, duplicate review, queue, settings, CSV reports | Safe reconciliation: outages never remove jobs |
| Save jobs, email job alerts, one-click unsubscribe | Role-based access (7 roles, least privilege) | Mock recruitment API (FastAPI) with failure scenarios |
| Accessible (WCAG 2.2 AA-oriented) and mobile friendly | Audit log, provider health, failure emails | JSON API + OpenAPI, multisite, Docker, Helm, Terraform, CI/CD |

## Screenshots

Real screenshots of the running application (Playwright). **Full gallery with all 58 screenshots:
[docs/screenshots.md](docs/screenshots.md).**

| Search jobs (Drupal Views) | Job details |
| --- | --- |
| <img src="docs/screenshots/frontend/02-search-jobs.png" alt="Search jobs" width="440"> | <img src="docs/screenshots/frontend/05-job-details.png" alt="Job details" width="440"> |
| **Integration dashboard** | **Job sources** |
| <img src="docs/screenshots/backend/01-dashboard.png" alt="Dashboard" width="440"> | <img src="docs/screenshots/backend/02-job-sources.png" alt="Job sources" width="440"> |

<details>
<summary><b>Public website — 31 screenshots</b></summary>

| | |
| --- | --- |
| Homepage<br><img src="docs/screenshots/frontend/01-home.png" width="420"> | Search jobs<br><img src="docs/screenshots/frontend/02-search-jobs.png" width="420"> |
| Filtered search with chips<br><img src="docs/screenshots/frontend/03-search-filtered.png" width="420"> | Faceted Solr search<br><img src="docs/screenshots/frontend/04-search-api-facets.png" width="420"> |
| Job details<br><img src="docs/screenshots/frontend/05-job-details.png" width="420"> | Featured jobs<br><img src="docs/screenshots/frontend/06-featured-jobs.png" width="420"> |
| Latest jobs<br><img src="docs/screenshots/frontend/07-latest-jobs.png" width="420"> | Remote jobs<br><img src="docs/screenshots/frontend/08-remote-jobs.png" width="420"> |
| Hybrid jobs<br><img src="docs/screenshots/frontend/09-hybrid-jobs.png" width="420"> | Federal government jobs<br><img src="docs/screenshots/frontend/10-federal-government-jobs.png" width="420"> |
| IT jobs<br><img src="docs/screenshots/frontend/11-it-jobs.png" width="420"> | Drupal jobs<br><img src="docs/screenshots/frontend/12-drupal-jobs.png" width="420"> |
| AI and ML jobs<br><img src="docs/screenshots/frontend/13-ai-ml-jobs.png" width="420"> | Cybersecurity jobs<br><img src="docs/screenshots/frontend/14-cybersecurity-jobs.png" width="420"> |
| DevOps jobs<br><img src="docs/screenshots/frontend/15-devops-jobs.png" width="420"> | Departments<br><img src="docs/screenshots/frontend/16-departments.png" width="420"> |
| Jobs by department<br><img src="docs/screenshots/frontend/17-jobs-by-department.png" width="420"> | Organizations<br><img src="docs/screenshots/frontend/18-organizations.png" width="420"> |
| Jobs by organization<br><img src="docs/screenshots/frontend/19-jobs-by-organization.png" width="420"> | Locations<br><img src="docs/screenshots/frontend/20-locations.png" width="420"> |
| Jobs by location<br><img src="docs/screenshots/frontend/21-jobs-by-location.png" width="420"> | Career resources<br><img src="docs/screenshots/frontend/22-career-resources.png" width="420"> |
| About<br><img src="docs/screenshots/frontend/23-about.png" width="420"> | FAQ<br><img src="docs/screenshots/frontend/24-faq.png" width="420"> |
| Contact<br><img src="docs/screenshots/frontend/25-contact.png" width="420"> | Accessibility statement<br><img src="docs/screenshots/frontend/26-accessibility-statement.png" width="420"> |
| Privacy policy<br><img src="docs/screenshots/frontend/27-privacy-policy.png" width="420"> | API documentation<br><img src="docs/screenshots/frontend/28-api-documentation.png" width="420"> |
| Saved jobs (signed out)<br><img src="docs/screenshots/frontend/29-saved-jobs-signed-out.png" width="420"> | Job alerts (signed out)<br><img src="docs/screenshots/frontend/30-job-alerts-signed-out.png" width="420"> |
| Sign in<br><img src="docs/screenshots/frontend/31-sign-in.png" width="420"> | |

</details>

<details>
<summary><b>Job seeker account — 3 screenshots</b></summary>

| | | |
| --- | --- | --- |
| Job saved<br><img src="docs/screenshots/account/01-job-saved.png" width="280"> | Saved jobs<br><img src="docs/screenshots/account/02-saved-jobs.png" width="280"> | Job alerts<br><img src="docs/screenshots/account/03-job-alerts.png" width="280"> |

</details>

<details>
<summary><b>Administration (back end) — 18 screenshots</b></summary>

| | |
| --- | --- |
| Dashboard<br><img src="docs/screenshots/backend/01-dashboard.png" width="420"> | Job sources<br><img src="docs/screenshots/backend/02-job-sources.png" width="420"> |
| Add job source<br><img src="docs/screenshots/backend/03-add-job-source.png" width="420"> | Edit job source<br><img src="docs/screenshots/backend/04-edit-job-source.png" width="420"> |
| Synchronize provider<br><img src="docs/screenshots/backend/05-synchronize-provider.png" width="420"> | Test connection<br><img src="docs/screenshots/backend/06-test-connection.png" width="420"> |
| Upload JSON/CSV<br><img src="docs/screenshots/backend/07-upload-json.png" width="420"> | Synchronization history<br><img src="docs/screenshots/backend/08-synchronization-history.png" width="420"> |
| Run details<br><img src="docs/screenshots/backend/09-synchronization-run.png" width="420"> | Errors and quarantine<br><img src="docs/screenshots/backend/10-errors-and-quarantine.png" width="420"> |
| Quarantined record<br><img src="docs/screenshots/backend/11-quarantined-record.png" width="420"> | Duplicate review<br><img src="docs/screenshots/backend/12-duplicate-review.png" width="420"> |
| Queue<br><img src="docs/screenshots/backend/13-queue.png" width="420"> | Settings<br><img src="docs/screenshots/backend/14-settings.png" width="420"> |
| Reports<br><img src="docs/screenshots/backend/15-reports.png" width="420"> | Job Listing edit form<br><img src="docs/screenshots/backend/16-job-listing-edit-form.png" width="420"> |
| Views UI<br><img src="docs/screenshots/backend/17-views-ui.png" width="420"> | Search API index<br><img src="docs/screenshots/backend/18-search-api-index.png" width="420"> |

</details>

<details>
<summary><b>Mobile — 6 screenshots</b></summary>

| | | |
| --- | --- | --- |
| Home<br><img src="docs/screenshots/mobile/01-home.png" width="240"> | Search<br><img src="docs/screenshots/mobile/02-search-jobs.png" width="240"> | Job details<br><img src="docs/screenshots/mobile/03-job-details.png" width="240"> |
| FAQ<br><img src="docs/screenshots/mobile/04-faq.png" width="240"> | Departments<br><img src="docs/screenshots/mobile/05-departments.png" width="240"> | Navigation menu<br><img src="docs/screenshots/mobile/06-navigation-menu.png" width="240"> |

</details>

## How it works

```mermaid
flowchart LR
  P["10 recruitment systems<br/>(REST · SFTP · S3 · CSV)"] --> A[Provider plugins]
  A --> N[Normalize] --> V[Validate]
  V -->|invalid| X[(Quarantine)]
  V -->|valid| Q[(Queue)] --> W[Workers] --> I[Idempotent importer]
  I --> D[(Drupal: Job Listing nodes)]
  D --> VW[Drupal Views] --> UI[USWDS career portal]
  D --> S[Search API / Solr] --> UI
  D --> API["/api/v1 JSON API"]
  D --> AD[Dashboard and reports]
```

1. **Fetch** — each provider adapter reads its own API or file format (paging, auth, retries, rate limits).
2. **Normalize** — dates, salaries, locations, HTML and taxonomy terms become one canonical format.
3. **Validate** — JSON Schema and business rules; bad records go to quarantine with reasons.
4. **Queue and import** — workers create, update or skip each job; a database unique key prevents duplicates.
5. **Keep current** — expired jobs are unpublished; missing jobs are closed only after a complete snapshot and a grace period.
6. **Publish** — visitors only ever read Drupal's own data, so a provider outage never breaks the site.

More: [docs/architecture.md](docs/architecture.md) · [docs/synchronization.md](docs/synchronization.md)

## Technology stack

| Area | Technologies |
| --- | --- |
| CMS and backend | Drupal 11.4, PHP 8.3, MySQL 8, Drush 13, Redis |
| Drupal APIs | Entity, Field, Plugin, Form, Queue, Batch, Cache, Lock, State, Config, Database, Migrate, Events, Views, Access |
| Contributed modules | Search API, Search API Solr, Facets 3, Better Exposed Filters, Paragraphs, Pathauto, Metatag, Key, Redis, Migrate Plus/Tools, Feeds |
| Front end | USWDS 3, Twig, Single Directory Components, Sass, vanilla JavaScript, Layout Builder |
| Integration | Guzzle, OAuth 2.0, phpseclib (SFTP), AWS SDK (S3), json-machine (streaming JSON), JSON Schema |
| Mock services | Python 3, FastAPI, Mailpit |
| Testing | PHPUnit 11, Playwright, axe-core, pytest, PHPStan, PHP_CodeSniffer, ESLint |
| DevOps | DDEV, Docker, Helm, Kubernetes (EKS), Terraform, GitHub Actions, AWS |

## Getting started (step by step)

These steps take a new developer from nothing to a running site with imported jobs in about
**10–15 minutes** (most of it is the first download of Docker images).

### Step 1 — Install the prerequisites

| Tool | Why | Install |
| --- | --- | --- |
| **Git** | download the code | <https://git-scm.com/downloads> |
| **Docker** | runs all services in containers | Docker Desktop (macOS/Windows) or Docker Engine (Linux) |
| **DDEV** (1.25 or newer) | local Drupal environment | <https://ddev.readthedocs.io/en/stable/users/install/> |
| Node.js 22 *(optional)* | only to run Playwright tests or rebuild the theme | <https://nodejs.org> |
| Python 3.12+ *(optional)* | only to regenerate fixtures or test the mock API | <https://www.python.org> |

You do **not** need PHP, Composer, MySQL or Solr on your computer — DDEV provides them.

<details>
<summary>macOS</summary>

```bash
brew install --cask docker        # then start Docker Desktop once
brew install ddev/ddev/ddev
mkcert -install                    # trusted local HTTPS (installed with DDEV)
```
Keep the project on an **APFS** volume. External drives formatted as **exFAT do not work** (Docker
cannot build there). If you must use an external exFAT drive, create an APFS disk image on it:

```bash
hdiutil create -size 60g -type SPARSEBUNDLE -fs APFS -volname hrflow-dev ~/hrflow-dev.sparsebundle
hdiutil attach ~/hrflow-dev.sparsebundle      # then clone into /Volumes/hrflow-dev
```
</details>

<details>
<summary>Windows</summary>

Install **WSL2** with Ubuntu (`wsl --install`), Docker Desktop with WSL integration enabled, then
install DDEV **inside Ubuntu** following the DDEV WSL2 guide. Clone the project inside the WSL
file system (for example `~/projects`), not under `/mnt/c`.
</details>

<details>
<summary>Linux</summary>

Install Docker Engine (and add your user to the `docker` group), then
`curl -fsSL https://ddev.com/install.sh | bash` and run `mkcert -install`.
</details>

Check everything is ready:
```bash
git --version && docker --version && ddev --version
```

### Step 2 — Download the code
```bash
git clone https://github.com/anisur-rahman/hrflow-drupal-job-integration.git
cd hrflow-drupal-job-integration
```

### Step 3 — Install and start everything (one command)
```bash
scripts/setup.sh
```
This script:
1. starts DDEV — web server, MySQL, the **mock recruitment API**, Redis, Solr and Mailpit;
2. installs PHP dependencies with Composer (inside the container);
3. installs Drupal from the exported configuration in `config/sync`;
4. prepares Solr search (falls back to database search if Solr is unavailable);
5. creates demo pages, menus and local demo accounts;
6. imports jobs from all 10 simulated providers (116 jobs: 108 open, 8 closed or expired).

When it finishes it prints the site URL and a one-time admin login link.

> ⚠️ `setup.sh` replaces the **local** DDEV database. Run it again any time you want a clean reset.

### Step 4 — Open the site

| What | URL |
| --- | --- |
| Career portal | <https://hrflow-career-connect.ddev.site> |
| Job search | <https://hrflow-career-connect.ddev.site/careers/jobs> |
| Integration dashboard | <https://hrflow-career-connect.ddev.site/admin/hrflow/jobs/dashboard> |
| Mock recruitment API (Swagger) | <https://hrflow-career-connect.ddev.site:8444/docs> |
| Captured emails (Mailpit) | <https://hrflow-career-connect.ddev.site:8026> |
| Solr admin | <https://hrflow-career-connect.ddev.site:8943> |

Or simply run `ddev launch`.

### Step 5 — Sign in with a demo account (local only)

| Username | Password | What you can try |
| --- | --- | --- |
| `admin` | `admin` | everything |
| `jobseeker` | `demo-jobseeker` | save jobs, create job alerts |
| `operator` | `demo-operator` | run syncs, upload files, retry errors |
| `integrationadmin` | `demo-integrationadmin` | configure providers and settings |
| `hrmanager` | `demo-hrmanager` | edit and feature jobs, review duplicates |
| `editor` | `demo-editor` | edit pages and the homepage layout |
| `auditor` | `demo-auditor` | read-only dashboard, history, errors, reports |

A one-time admin link is always available with `ddev drush uli`.
All local URLs, logins and service credentials in one place: **[docs/local-access.md](docs/local-access.md)**.

### Step 6 — Try the integration
```bash
ddev drush hrflow:jobs:status                          # providers, health, queue
ddev drush hrflow:jobs:sync --dry-run --format=table   # preview what would change
ddev drush hrflow:jobs:sync --process                  # synchronize and import

# Simulate a provider outage: existing jobs are kept.
ddev exec 'curl -s -X POST -H "X-Admin-Key: dev-admin-key" "http://mockapi:8000/admin/scenarios/usajobs?scenario=outage"'
ddev drush hrflow:jobs:sync --source=usajobs_federal --process
ddev exec 'curl -s -X POST -H "X-Admin-Key: dev-admin-key" http://mockapi:8000/admin/reset'
```
Scenarios: `outage`, `error`, `rate_limit`, `unauthorized`, `forbidden`, `invalid_json`, `slow`,
`empty`, `partial`, `v2` (updated snapshot with changed, closed and removed jobs).

### Step 7 — Run the tests
```bash
ddev exec vendor/bin/phpunit -c phpunit.xml.dist           # PHPUnit: unit, kernel, functional

cd tests/playwright && npm ci && npx playwright install chromium
npx playwright test --project=chromium-desktop --project=chromium-mobile   # E2E + accessibility
cd ../..
```

### Step 8 — Stop, restart or reset
```bash
ddev stop            # stop containers (data is kept)
ddev start           # start again
scripts/setup.sh     # full clean reinstall
ddev delete -O       # remove the project's containers and database
```

**Optional:** `scripts/multisite-setup.sh` installs the Federal and Commercial portals
([docs/multisite.md](docs/multisite.md)). Problems? See [docs/troubleshooting.md](docs/troubleshooting.md).

## Project structure

```text
hrflow-drupal-job-integration/
├── README.md                    You are here
├── IMPLEMENTATION_PLAN.md       Phases and acceptance criteria
├── PROJECT_STATUS.md            What is done, test results, known issues
├── AGENTS.md                    Conventions for contributors and coding agents
├── composer.json / .lock        Drupal 11 + contributed modules (recommended-project layout)
├── .env.example                 Every environment variable, documented
├── .ddev/                       DDEV config + mock API, Redis and Solr services
├── .github/workflows/           CI, E2E + accessibility, security scans, images, manual deploy
├── config/sync/                 Exported Drupal configuration (content types, Views, roles, ...)
├── data/                        Fictional provider fixtures (JSON, CSV, SFTP, S3, updates)
├── mock-api/                    FastAPI recruitment simulator + pytest tests + Dockerfile
├── scripts/
│   ├── setup.sh                 One-command local install
│   ├── import-jobs.sh           Sync all providers
│   ├── multisite-setup.sh       Federal + Commercial demo sites
│   ├── backup.sh / deploy.sh    Backup and controlled deployment steps
│   ├── generate_fixtures.py     Builds data/ (deterministic)
│   ├── generate_jobs.py         1k-100k synthetic jobs for benchmarks
│   └── benchmark/               Import and concurrency benchmarks
├── web/                         Drupal document root
│   ├── modules/custom/
│   │   ├── hrflow_job_core/         Job Listing type, fields, vocabularies, roles
│   │   ├── hrflow_job_import/       Providers, pipeline, queue, admin UI, Drush
│   │   ├── hrflow_job_search/       Views, Views plugins, browse pages, JSON-LD
│   │   │   └── modules/hrflow_job_search_api/   Search API + Solr + Facets
│   │   ├── hrflow_job_api/          /api/v1 + OpenAPI
│   │   ├── hrflow_job_saved/        Saved jobs
│   │   ├── hrflow_job_alert/        Job alerts and emails
│   │   ├── hrflow_job_reporting/    Metrics, reports, CSV export
│   │   ├── hrflow_job_dashboard/    Admin dashboard and charts
│   │   ├── hrflow_site/             Pages, homepage layout, menus, demo content
│   │   └── hrflow_migrate_demo/     Isolated Migrate Plus and Feeds demos
│   ├── themes/custom/hrflow_uswds/  USWDS theme: components/, templates/, src/scss/, js/, dist/
│   └── sites/                       default, federal, commercial (multisite)
├── tests/playwright/            End-to-end, API, account, responsive, accessibility, screenshots
├── infrastructure/
│   ├── docker/                  Production Dockerfile (php-fpm app + nginx web), configs
│   ├── helm/hrflow/             Kubernetes: web, workers, CronJobs, deploy Job, HPA, ingress
│   ├── terraform/               AWS: VPC, EKS, RDS, Redis, EFS, S3, ECR, WAF, CloudFront, OIDC
│   └── ecs/                     ECS/Fargate alternative
└── docs/                        23 guides + screenshots gallery + benchmarks
```

## Everyday commands

| Task | Command |
| --- | --- |
| Sync all providers and import | `ddev drush hrflow:jobs:sync --process` |
| Sync one provider | `ddev drush hrflow:jobs:sync --source=usajobs` |
| Dry run | `ddev drush hrflow:jobs:sync --dry-run --format=table` |
| Status, health and queue | `ddev drush hrflow:jobs:status` |
| Expire past-closing jobs | `ddev drush hrflow:jobs:expire` |
| Retry failed records | `ddev drush hrflow:jobs:retry-failed --process` |
| Reconcile with a fresh snapshot | `ddev drush hrflow:jobs:reconcile --fetch` |
| Validate a file | `ddev drush hrflow:jobs:validate --source=usajobs_federal --file=data/invalid-jobs.json` |
| Report | `ddev drush hrflow:jobs:report --days=7` |
| Process the queue | `ddev drush queue:run hrflow_job_import` |
| Send job alerts | `ddev drush hrflow:alerts:send` |
| Export configuration | `ddev drush cex -y` |
| Rebuild the theme | `cd web/themes/custom/hrflow_uswds && npm ci && npm run build` |

## Public API

```bash
curl "https://hrflow-career-connect.ddev.site/api/v1/jobs?keyword=drupal&remote=1&salary_min=120000&sort=salary"
curl "https://hrflow-career-connect.ddev.site/api/v1/jobs/42"
curl "https://hrflow-career-connect.ddev.site/api/v1/jobs/stats"
curl "https://hrflow-career-connect.ddev.site/api/v1/departments"
```
Documentation at `/api/docs`, OpenAPI 3 at `/api/v1/openapi.json`, RSS at `/careers/jobs/rss`.
Details: [docs/api-integration.md](docs/api-integration.md).

## Testing and quality

| Check | Result |
| --- | --- |
| PHPUnit (unit, kernel, functional) | 75 tests, 473 assertions — pass |
| Playwright E2E + axe-core (desktop and mobile) | all pass |
| Mock API (pytest) | 16 pass |
| PHP_CodeSniffer (Drupal standards) | 0 errors |
| PHPStan level 5 | no errors |
| Dependency audits (Composer, npm, pip) | no known vulnerabilities |
| GitHub Actions (CI, E2E, security, images) | passing |

Measured performance: 100,000 jobs imported by 4 parallel workers in 801 s with zero duplicates;
streaming a 59 MB file peaks at 31.5 MB of memory; cached pages respond in under 30 ms locally.
See [docs/testing.md](docs/testing.md) and [docs/performance.md](docs/performance.md).

## Deployment

Production images (`infrastructure/docker`), a Helm chart that separates web pods, queue workers,
CronJobs and a one-time deploy Job (`infrastructure/helm/hrflow`), and Terraform for AWS
(`infrastructure/terraform`). The deploy workflow runs **only** when started manually and approved.
See [docs/aws-deployment.md](docs/aws-deployment.md) and [docs/backup-rollback.md](docs/backup-rollback.md).

## Documentation

| Getting started | Integration | Front end and search | Operations |
| --- | --- | --- | --- |
| [Installation](docs/installation.md) · [Local access](docs/local-access.md) | [Architecture](docs/architecture.md) | [Views configuration](docs/views-configuration.md) | [Synchronization](docs/synchronization.md) |
| [Development guide](docs/development-guide.md) | [API integration](docs/api-integration.md) | [Search API and Solr](docs/search-api-solr.md) | [Queue processing](docs/queue-processing.md) |
| [Troubleshooting](docs/troubleshooting.md) | [Provider adapters](docs/provider-adapters.md) | [USWDS theme](docs/uswds-theme.md) | [Cron configuration](docs/cron-configuration.md) |
| [Screenshots](docs/screenshots.md) | [JSON field mapping](docs/json-field-mapping.md) | [Accessibility](docs/accessibility.md) | [Security](docs/security.md) |
| [Interview guide](docs/interview-guide.md) | [Database design](docs/database-design.md) | [Testing](docs/testing.md) | [Performance](docs/performance.md) |
| [Implementation plan](IMPLEMENTATION_PLAN.md) | [Content model](docs/content-model.md) | [Multisite](docs/multisite.md) | [AWS deployment](docs/aws-deployment.md) |
| [Project status](PROJECT_STATUS.md) | | | [Backup and rollback](docs/backup-rollback.md) |

## Known limitations

- Provider adapters follow simulated sample formats; connecting a real recruitment system needs its documented API, credentials and approval.
- The SFTP adapter's remote mode is implemented but was only exercised with the local inbox.
- Helm and Terraform are validated but have not been applied to a real AWS account.
- Listing response times were measured with 116 jobs, not 100,000.
- Formal accessibility conformance requires the manual review in [docs/accessibility.md](docs/accessibility.md).
- Trivy results are not uploaded to GitHub code scanning on a private repository (needs Advanced Security).

---

<div align="center">
Built with Drupal 11 · All data is fictional · Not an official government website
</div>
