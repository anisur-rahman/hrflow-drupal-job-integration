# HRFlow Career Connect – Implementation plan

Each phase lists deliverables and the acceptance criteria used to call it done.
Current status is tracked in [PROJECT_STATUS.md](PROJECT_STATUS.md).

| # | Phase | Acceptance criteria |
| --- | --- | --- |
| 1 | Inspect starter, fix issues | Starter kept as first commit; defects recorded; functionality superseded by new modules |
| 2 | Drupal 11 + DDEV | `scripts/setup.sh` installs a working site on ARM64 DDEV from an empty database |
| 3 | Content model | `job_listing` (38 fields), 11 vocabularies, roles, restricted text format exported; spelling variants resolve to one term |
| 4 | Mock recruitment API | 10 providers, pagination, auth, 401/403/429/5xx, invalid JSON, ETags, Swagger; pytest green; reachable at `http://mockapi:8000` |
| 5 | Provider adapters + normalization | All fixture formats normalize to the canonical schema; invalid records rejected with reasons |
| 6 | Import pipeline + duplicate prevention | Re-imports create zero duplicates; concurrent insert race rolls back and retries |
| 7 | Sync, retries, expiration, reconciliation | Outage/empty/partial/invalid responses never close valid jobs; grace period honoured |
| 8 | Views + REST | 20 View displays, custom Views plugins, `/api/v1` + OpenAPI; only public data exposed |
| 9 | USWDS theme + pages | 25 pages return 200; axe-core serious/critical = 0 on desktop and mobile |
| 10 | Administration | Dashboard and 9 admin pages; role access matrix enforced; metrics from the database |
| 11 | Search API, Solr, Facets | Relevance search on database and Solr backends; inactive jobs excluded from index |
| 12 | Saved jobs + alerts | Save/remove; alert digests via Mail API (Mailpit/test collector); token unsubscribe |
| 13 | Security + accessibility | Host allowlist, HTTPS-only, redaction, CSRF, no secrets in config; manual a11y procedure documented |
| 14 | Testing + performance | PHPUnit and Playwright suites pass; benchmarks recorded from real runs |
| 15 | Multisite | Federal and commercial sites with separate databases, providers, caches and indexes |
| 16 | Docker, CI/CD, Helm, Terraform | Image builds; Helm lints; Terraform validates; no deploy without approval |
| 17 | Documentation + final verification | Docs set complete; real screenshots; fresh install from `config/sync` verified |
