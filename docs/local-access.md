# Local access: URLs and logins

Everything below works **only on your own computer** after running `scripts/setup.sh`
(see [installation.md](installation.md)). These are development-only credentials; never use them
on a real server.

## Start the site

```bash
cd hrflow-drupal-job-integration
ddev start
ddev launch            # opens the site in your browser
```

> macOS with an external exFAT drive: mount the APFS disk image first, for example
> `hdiutil attach "/Volumes/SANDISK SSD/drupal/hrflow-dev.sparsebundle"`, then
> `cd /Volumes/hrflow-dev/hrflow-drupal-job-integration`.

## Website and admin

| What | URL |
| --- | --- |
| Career portal (home) | https://hrflow-career-connect.ddev.site |
| Job search | https://hrflow-career-connect.ddev.site/careers/jobs |
| Admin login page | https://hrflow-career-connect.ddev.site/user/login |
| Integration dashboard | https://hrflow-career-connect.ddev.site/admin/hrflow/jobs/dashboard |
| Job sources (providers) | https://hrflow-career-connect.ddev.site/admin/hrflow/jobs/sources |
| Upload JSON/CSV | https://hrflow-career-connect.ddev.site/admin/hrflow/jobs/upload |
| Synchronization history | https://hrflow-career-connect.ddev.site/admin/hrflow/jobs/history |
| Errors and quarantine | https://hrflow-career-connect.ddev.site/admin/hrflow/jobs/errors |
| Integration settings | https://hrflow-career-connect.ddev.site/admin/hrflow/jobs/settings |
| API documentation | https://hrflow-career-connect.ddev.site/api/docs |

## Logins

| Username | Password | Role |
| --- | --- | --- |
| `admin` | `admin` | Site administrator (everything) |
| `jobseeker` | `demo-jobseeker` | Registered job seeker (saved jobs, job alerts) |
| `editor` | `demo-editor` | Content editor |
| `hrmanager` | `demo-hrmanager` | HR manager |
| `operator` | `demo-operator` | Integration operator |
| `integrationadmin` | `demo-integrationadmin` | Integration administrator |
| `auditor` | `demo-auditor` | Auditor (read-only) |

Forgot or changed the admin password? Get a one-time login link:

```bash
ddev drush uli
ddev drush user:password admin "admin"     # reset the password
```

## Development services

| Service | URL | Credentials |
| --- | --- | --- |
| Mock recruitment API (Swagger UI) | https://hrflow-career-connect.ddev.site:8444/docs | API key `dev-mock-api-key`; admin key `dev-admin-key` |
| Mailpit (captured emails) | https://hrflow-career-connect.ddev.site:8026 | none |
| Solr admin | https://hrflow-career-connect.ddev.site:8943 | `solr` / `SolrRocks` |
| Database | `ddev mysql` or `ddev describe` for the host port | `db` / `db` (root: `root`) |

## Multisite portals (after `scripts/multisite-setup.sh`)

| Site | URL | Admin login |
| --- | --- | --- |
| Federal Careers Portal | https://federal.hrflow-career-connect.ddev.site | `admin` / `admin` |
| Commercial Careers Portal | https://commercial.hrflow-career-connect.ddev.site | `admin` / `admin` |

Login link for a multisite: `ddev drush -l https://federal.hrflow-career-connect.ddev.site uli`.
