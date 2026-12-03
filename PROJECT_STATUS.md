# Project status

Last updated: 2026-12-03. Environment: macOS (Apple Silicon), DDEV 1.25.1, Drupal 11.4.14,
PHP 8.3.30, MySQL 8.0, Drush 13.8, Redis 8, Solr 9 (SolrCloud), Node 22/25, Python 3.13.

## Phase status
| # | Phase | Status | Verification |
| --- | --- | --- | --- |
| 1 | Inspect starter, fix issues | Done | Starter kept as first commit; superseded by new modules |
| 2 | Drupal 11 + DDEV | Done | `scripts/setup.sh` fresh install from `config/sync` in ~75 s |
| 3 | Content model | Done | 38 fields, 11 vocabularies, roles, configuration exported |
| 4 | Mock API | Done | 16 pytest tests; reachable at `http://mockapi:8000` |
| 5 | Provider adapters | Done | 10 adapters import from the mock API |
| 6 | Pipeline + duplicates | Done | Kernel tests incl. a real insert race; 0 duplicates at 100k |
| 7 | Sync/retries/expiry/reconciliation | Done | Outage, empty, partial, invalid, 401, 429 scenarios close nothing |
| 8 | Views + REST | Done | 20 displays, custom plugins, `/api/v1` + OpenAPI (validated) |
| 9 | USWDS theme + pages | Done | 25 pages; axe-core clean on desktop + mobile |
| 10 | Administration | Done | Access matrix functional test |
| 11 | Search API/Solr/Facets | Done | Database and Solr backends both tested |
| 12 | Saved jobs + alerts | Done | Functional + Playwright; mail via Mailpit / test collector |
| 13 | Security + accessibility | Done | URL policy, redaction, sanitizer tests; dependency audits clean |
| 14 | Testing + performance | Done | See results below |
| 15 | Multisite | Done | Federal 47 jobs / Commercial 69 jobs, isolated |
| 16 | Docker/CI/Helm/Terraform | Done (not deployed) | Images build; Helm lints; Terraform validates |
| 17 | Docs + verification | Done | 23 docs, README, real screenshots |

## Test results (local)
- PHPUnit: 75 tests, 473 assertions — OK (62 unit, 9 kernel, 4 functional).
- Playwright: 75 passed, 9 skipped by design (desktop + Pixel 7), including axe-core on 17 pages; 58 screenshots captured separately.
- Mock API pytest: 16 passed.
- phpcs: 0 errors, 14 warnings. PHPStan level 5: no errors (45 baselined type-inference notes).
- ESLint clean; OpenAPI valid; Helm lint pass; Terraform validate pass.
- composer audit, npm audit, pip-audit: no known vulnerabilities (after upgrading FastAPI/Starlette).
- Docker: `app` and `web` images build; Drush runs in `app`; nginx config passes as non-root.

## Benchmarks (measured)
10,000 jobs: 143 s on one worker (~70 rec/s, 62 MB peak). 100,000 jobs: 801 s with 4 concurrent
workers, 0 failures, 0 duplicates. Streaming 100,000 records: 31.5 MB peak. Cached listing pages
7–25 ms, uncached 22–90 ms (116 jobs). Details in `docs/performance.md`.

## Bugs found by tests and fixed
Drupal 11 `setPublished()` signature (closed jobs stayed published); Merge query losing key columns
(saved jobs failed, duplicates stored as 0/0); lazily created `queue` table crashed the queue page;
missing route provider; `ControllerBase::getRequest()` calls; serialization-unsafe readonly
properties; AJAX filter chips pointing at `/views/ajax`; colour contrast, target size, mobile
overflow and hidden mobile pagination; missing Views config schema; vulnerable Starlette version.

## Known issues and limitations
- Adapters use simulated contracts; enabling a real provider requires a verified mapping and credentials.
- SFTP remote mode (phpseclib + host-key check) is implemented but untested against a real SFTP server.
- Helm, Terraform and the deploy workflow have not been applied to AWS (no account/approval).
- GitHub Actions: all four workflows (CI, E2E + accessibility in DDEV, security scans, container images) pass on GitHub; SARIF upload to code scanning is skipped on the private repo (needs Advanced Security).
- Listing response times with 100,000 jobs were not measured.
- Manual screen-reader testing (docs/accessibility.md) has not been performed.
- The project must live on APFS/ext4: DDEV cannot build containers on exFAT volumes.
