# Installation (local development)

## Requirements
macOS (Apple Silicon or Intel) or Linux, Docker Desktop, [DDEV](https://ddev.com) ≥ 1.25, Git,
Node.js 22 LTS (theme build, Playwright) and Python 3.12+ (fixtures, mock API tests).
Composer, PHP and Drush run inside DDEV.

> **macOS + external drives:** DDEV cannot build containers on exFAT volumes (macOS writes `._*`
> metadata files that break Docker builds). Use an APFS volume, for example an APFS sparse bundle
> on the external drive: `hdiutil create -size 60g -type SPARSEBUNDLE -fs APFS -volname hrflow-dev hrflow-dev.sparsebundle`.

## Install
```bash
git clone https://github.com/anisur-rahman/hrflow-drupal-job-integration.git
cd hrflow-drupal-job-integration
scripts/setup.sh            # starts DDEV, installs from config/sync, seeds demo content, imports jobs
```
`setup.sh` is destructive for the **local** database. It:
1. starts DDEV (web, MySQL 8, mock API, Redis, SolrCloud, Mailpit);
2. runs `composer install`;
3. `drush site:install --existing-config` from `config/sync`;
4. uploads the Solr configset (falls back to the database backend if Solr is unavailable);
5. seeds canonical terms, demo pages, menus and local demo accounts;
6. synchronizes all 10 mock providers and imports the jobs.

Verified on 2026-12-03: a fresh run completes in about 75 seconds and imports 116 jobs
(108 active, 8 closed/expired).

## URLs
| URL | Purpose |
| --- | --- |
| https://hrflow-career-connect.ddev.site | Career portal |
| https://hrflow-career-connect.ddev.site/admin/hrflow/jobs/dashboard | Integration dashboard |
| https://hrflow-career-connect.ddev.site:8444/docs | Mock API Swagger UI |
| https://hrflow-career-connect.ddev.site:8026 | Mailpit (captured email) |
| https://hrflow-career-connect.ddev.site:8943 | Solr admin (solr / SolrRocks, local only) |

## Demo accounts (local only)
See also [local-access.md](local-access.md) for every URL and credential.

Created by `drush hrflow:site:seed --users`, which refuses to run unless `HRFLOW_ENV=local`.

| User | Password | Role |
| --- | --- | --- |
| admin | admin | Administrator |
| jobseeker | demo-jobseeker | Registered job seeker |
| editor | demo-editor | Content editor |
| hrmanager | demo-hrmanager | HR manager |
| operator | demo-operator | Integration operator |
| integrationadmin | demo-integrationadmin | Integration administrator |
| auditor | demo-auditor | Auditor |

## Multisite
`scripts/multisite-setup.sh` installs the Federal and Commercial portals; see [multisite.md](multisite.md).
