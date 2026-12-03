# API integration

## Outbound requests (providers)
All provider HTTP traffic goes through `JobApiClient`:

| Concern | Behaviour |
| --- | --- |
| Allowlist (SSRF) | Host must match `HRFLOW_ALLOWED_PROVIDER_HOSTS` (settings.php, not editable in the UI). Metadata endpoints and link-local DNS results are always blocked. `@odata.nextLink`/`Link` URLs are re-checked. |
| TLS | `verify` is always on. Plain HTTP only for hosts in `HRFLOW_ALLOW_INSECURE_HTTP_HOSTS` (the local mock). |
| Redirects | Never followed. |
| Size | Bodies streamed and capped (`max_payload_bytes`, default 20 MB); large files streamed to private temp files. |
| Auth | API key header, bearer, HTTP Basic, OAuth 2.0 client credentials (token cached until expiry, refreshed once on 401), AWS default credential chain (S3), SFTP password/key with mandatory host-key fingerprint. |
| Rate limits | Client-side per-provider limit with the Flood API (cluster-wide). HTTP 429/5xx/timeouts retried with exponential backoff; `Retry-After` honoured up to `max_retry_after_seconds`, longer waits rescheduled by cron. |
| Conditional requests | `If-None-Match`/`If-Modified-Since` on scheduled runs; validators committed only after a successful run. Manual runs always download. |

## Error handling

| Error | Response |
| --- | --- |
| 401 | Refresh OAuth token once; otherwise run fails, health → degraded/down, admins emailed |
| 403 | Run fails, not retried until next interval |
| 404 | Run fails (configuration problem) |
| 429 / 5xx / timeout | Retried inline with backoff, then rescheduled (`next_attempt`) |
| Invalid JSON / wrong envelope | Run fails; nothing reconciled |
| Invalid record | Quarantined with reasons; other records continue |
| Lock contention / DB race | Item parked for backoff retry; dead-lettered after `max_retries` |
| Provider unavailable | Existing jobs untouched; expiration still runs on closing dates |

## Inbound API (`/api/v1`)
Read-only, anonymous, rate limited to 300 requests/minute per client IP; cache-tagged responses.

```bash
curl "https://hrflow-career-connect.ddev.site/api/v1/jobs?keyword=drupal&remote=1&salary_min=120000&sort=salary&per_page=5"
curl "https://hrflow-career-connect.ddev.site/api/v1/jobs/42"
curl "https://hrflow-career-connect.ddev.site/api/v1/jobs/stats"
curl "https://hrflow-career-connect.ddev.site/api/v1/departments"
curl "https://hrflow-career-connect.ddev.site/api/v1/organizations"
curl "https://hrflow-career-connect.ddev.site/api/v1/locations"
curl "https://hrflow-career-connect.ddev.site/api/v1/jobs/export?_format=json"   # Views REST export
curl "https://hrflow-career-connect.ddev.site/careers/jobs/rss"                   # RSS feed
```
Envelope: `{"data": [...], "meta": {"total", "page", "per_page", "total_pages", "sort"}, "links": {"self", "next", "prev"}}`.
Errors: `{"error": {"status": 400, "code": "invalid_parameter", "message": "..."}}`.
Specification: `/api/v1/openapi.json` (source `web/modules/custom/hrflow_job_api/openapi/openapi.yaml`), rendered at `/api/docs`.
Only active, published jobs and an explicit allowlist of public fields are returned.
