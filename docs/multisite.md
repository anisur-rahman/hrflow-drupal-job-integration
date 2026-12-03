# Multisite

Two demonstration sites share code and `config/sync` with the default site:

| Site | Directory | Database | Providers enabled | Solr collection |
| --- | --- | --- | --- | --- |
| Federal Careers Portal | `web/sites/federal` | `federal` | usajobs_federal, taleo_agencies, sharepoint_hr, internal_hr | hrflow_federal |
| Commercial Careers Portal | `web/sites/commercial` | `commercial` | workday_hrflow, greenhouse_enterprise, lever_fabrikam, s3_fabrikam, sftp_talentbridge, legacy_csv | hrflow_commercial |

```bash
scripts/multisite-setup.sh
open https://federal.hrflow-career-connect.ddev.site
open https://commercial.hrflow-career-connect.ddev.site
ddev drush -l https://federal.hrflow-career-connect.ddev.site hrflow:jobs:status
```

## Isolation
| Concern | How |
| --- | --- |
| Data (jobs, taxonomy, identities, runs, users) | Separate database per site |
| Provider configuration | `$config` overrides in each site's `settings.php` enable/disable feeds; credentials are per-site env vars |
| Private files / inbox | `private/<site>` (derived from `$site_path`) |
| Cache | `cache_prefix = hrflow_<site>_` (Redis) |
| Search | Separate DB index tables, or a separate Solr collection |
| Cron | One scheduler/cron per site (`drush -l <uri> cron`; one CronJob per site in Kubernetes) |
| Permissions | Users and roles live in each site's database |

Verified locally: Federal imported 47 jobs from its 4 feeds and Commercial 69 from its 6 feeds;
each site shows only its own jobs, site name and API statistics.

## Deployment
Production hostnames map to site directories through `HRFLOW_MULTISITE_HOSTS`
(`careers.federal.example=federal,careers.example=commercial`). Run `drush -l <uri> deploy` for
**each** site in the deploy Job, and give each site its own database credentials secret.
