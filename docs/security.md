# Security

| Control | Implementation |
| --- | --- |
| Secrets | Never in Git or exported config. Provider config stores references (`env:NAME`, `key:id`); `CredentialResolver` reads env vars or the Key module. Production env vars come from AWS Secrets Manager via External Secrets Operator / ECS `secrets`. CI checks `config/sync` for secret-looking values; gitleaks scans history. |
| SSRF | `UrlPolicy`: host allowlist from `HRFLOW_ALLOWED_PROVIDER_HOSTS` (ops-controlled, not UI-editable); HTTPS required except allowlisted local hosts; metadata IPs and link-local DNS blocked; redirects never followed; pagination links re-validated. Kubernetes NetworkPolicy + WAF at the edge. |
| TLS | Guzzle `verify` always on; ALB TLS 1.2+/1.3 policy; CloudFront TLSv1.2_2021; RDS/Redis/EFS encryption in transit and at rest. |
| SFTP | Host key SHA-256 fingerprint is mandatory and compared before authentication. |
| Payload limits | Response and upload size caps; JSON depth limit 64; per-run record limit. |
| Malicious JSON/HTML | JSON Schema validation; `HtmlSanitizer` drops script/style/iframe/svg/handlers/`javascript:`; stored in `job_restricted_html`; Twig auto-escaping. |
| Application URLs | HTTPS, domain names only, no credentials, no internal TLDs, optional per-provider domain allowlist; rendered with `rel="noopener noreferrer nofollow"`. |
| SQL injection | Entity queries and the Database API with placeholders; `escapeLike()` for LIKE. |
| CSRF | Form API tokens; `_csrf_token` on state-changing GET links (save job, alert pause/delete, provider enable/disable); unsubscribe requires POST confirmation. |
| Access control | Granular permissions and least-privilege roles (see below); internal fields hidden by `hook_entity_field_access`; API exposes an explicit field allowlist and active jobs only. |
| Uploads | `.json`/`.csv` only, size-limited, stored in `private://` (outside web root). |
| Rate limiting | API 300 req/min/IP (Flood API) + WAF rate rule; provider requests limited per feed. |
| Logging | Audit table + logger channel with `Redactor` (tokens, passwords, API keys, Basic/Bearer headers, signed URL parameters). |
| Dependencies | `composer audit`, `npm audit`, `pip-audit`, Trivy fs/image/IaC scans in CI. |
| Containers | Non-root php-fpm and nginx, capabilities dropped, seccomp RuntimeDefault, immutable ECR tags, scan on push. |

## Roles (least privilege)
| Role | Can do |
| --- | --- |
| Anonymous / registered job seeker | Read published content, API; job seekers save jobs and manage alerts |
| Content editor | Pages, homepage layout, edit job listings, media |
| HR manager | Feature/edit jobs, review duplicates, view dashboard/history/reports |
| Integration operator | Run syncs, upload files, view/retry errors, queue operations, dashboard |
| Integration administrator | Everything above + provider configuration and integration settings |
| Auditor | Read-only dashboard, history, errors (redacted), reports, revisions |
| Site administrator | Drupal `administrator` |
The matrix is enforced by `PortalFunctionalTest::testAdminAccessMatrix`.

## Credential configuration
1. Create the secret (e.g. `HRFLOW_WORKDAY_CLIENT_SECRET`) in AWS Secrets Manager (`hrflow/production/drupal`).
2. External Secrets syncs it into the pod environment.
3. On the provider form set *Client secret reference* to `env:HRFLOW_WORKDAY_CLIENT_SECRET`.
See `.env.example` for every variable.
