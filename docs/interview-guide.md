# Interview guide

## 60-second summary
I built HRFlow Career Connect, a Drupal 11 job aggregation platform that imports listings from ten
recruitment systems — REST APIs (USAJOBS-, Workday-, Greenhouse-, Lever-, Taleo-style, internal HR,
SharePoint via Graph), an SFTP drop, an S3 export and a legacy CSV — into Drupal content, and serves
them through Drupal Views, Search API/Solr with facets, and a documented JSON API. Each provider is a
plugin that maps its own schema; a shared pipeline normalizes, validates against JSON Schema,
deduplicates with a database unique key plus locks, and imports through the Queue API. It never
closes jobs on bad data: reconciliation only runs on complete snapshots with a grace period and a
circuit breaker. Everything is tested — 75 PHPUnit tests and 91 Playwright/axe tests — and it ships
with Docker images, a Helm chart, Terraform and GitHub Actions.

## Likely questions
- **Why not call provider APIs on page load?** Latency, rate limits, outages and search all argue for importing first; Views and Search API then work on local data.
- **How do you prevent duplicates?** Unique key on (provider feed, external ID) in `hrflow_job_identity`, Lock API per job, node + identity writes in one transaction; a lost race rolls back and retries as an update (tested). Cross-provider duplicates (same canonical URL or org + requisition) are *flagged* for review, never merged.
- **How do you detect changes?** SHA-256 over a fixed, sorted set of business fields, excluding volatile timestamps; unchanged records skip the node save.
- **What if a provider returns an empty list during an outage?** The run is not trusted: minimum records, missing-ratio threshold and complete-snapshot rules block reconciliation; missing jobs get a grace period first.
- **How do you compare hourly and annual salaries in different currencies?** Store the published values and calculated annual USD values; filter and sort on the calculated ones only.
- **How does it scale?** Streaming JSON (constant memory), queue workers scaled horizontally (100k jobs, 4 workers, 801 s, 0 duplicates in my benchmark), Redis, Solr, cache tags, ETags.
- **Security?** Host allowlist against SSRF, TLS always verified, secrets as references only, sanitized HTML + restricted text format, CSRF on links, least-privilege roles with a tested access matrix, redacted logs, dependency and container scanning.
- **Deployment?** Separate web, worker, CronJob and a single deploy Job running `drush deploy`; rollback requires a DB snapshot because Drupal schema updates are not reversible by `git revert`.

## Demo script (10 minutes)
1. Homepage → search with filters → job details (Apply, JSON-LD, related jobs).
2. `drush hrflow:jobs:sync --dry-run --format=table` → real sync → dashboard.
3. Mock API `v2` scenario → updated/closed jobs; `outage` scenario → nothing closed.
4. Errors page: quarantined malicious/invalid records with reasons.
5. `/api/docs` and `/api/v1/jobs?remote=1`.
6. Show the Helm chart and the deploy workflow's approval gate.
