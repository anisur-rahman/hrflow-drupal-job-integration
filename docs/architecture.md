# Architecture

HRFlow Career Connect imports job listings from third-party recruitment systems **into Drupal first**
and serves every public page from Drupal's own data (Views, Search API, `/api/v1`). Visitors never
trigger a call to a provider, so a provider outage cannot break the site.

## System architecture

```mermaid
flowchart LR
  subgraph Providers["Recruitment systems (simulated locally)"]
    U[USAJOBS] --- W[Workday] --- G[Greenhouse] --- L[Lever] --- T[Oracle Taleo]
    I[Internal HR] --- SP[SharePoint / Graph] --- SF[Agency SFTP] --- S3[AWS S3 export] --- CSV[Legacy CSV]
  end
  Providers -->|HTTPS / SFTP / S3| A[Provider adapters<br/>JobProvider plugins]
  A --> N[JobNormalizer<br/>dates · salary · location · HTML · taxonomy]
  N --> V[JobValidator<br/>JSON Schema + business rules]
  V -->|invalid| Q[(Quarantine)]
  V -->|valid| QU[(Drupal Queue<br/>hrflow_job_import)]
  QU --> WK[Queue workers] --> IM[JobImporter<br/>lock + transaction + identity key]
  IM --> DB[(MySQL<br/>Job Listing nodes + taxonomy)]
  DB --> VI[Drupal Views] --> PUB[Public career portal<br/>USWDS theme]
  DB --> SA[Search API<br/>DB or Solr] --> PUB
  DB --> API["/api/v1 JSON + OpenAPI"]
  DB --> DASH[Admin dashboard and reports]
  IM -. events .-> EV[Cache invalidation · reconciliation · expiry · notifications]
```

## Main components

| Layer | Implementation |
| --- | --- |
| Content | `job_listing` node type (38 fields), 11 vocabularies, canonical term registry (`hrflow_job_core`) |
| Integration | Provider config entity + attribute-discovered plugins, hardened HTTP client, streaming file reader (`hrflow_job_import`) |
| Processing | Queue API worker, Lock API, unique identity table, checksums, retry table, quarantine, reconciliation |
| Presentation | Views (`hrflow_job_listings`, 20 displays), custom Views plugins, USWDS theme with SDC components |
| Search | Search API index `hrflow_jobs` on database (dev) or SolrCloud; Facets 3 exposed filters |
| API | `/api/v1/*` controllers, Views REST export, RSS, OpenAPI 3 |
| Operations | Drush commands, cron scheduler, dashboard, reports, audit log |
| Deployment | Docker (php-fpm + nginx images), Helm on EKS, Terraform, GitHub Actions |

## Key decisions

1. **Import, then render.** Performance, reliability and searchability come from local data.
2. **Provider adapters are plugins.** A new provider is one class + one config entity; the
   pipeline is unchanged (see [provider-adapters.md](provider-adapters.md)).
3. **Identity table with a database unique key** is the final guard against duplicates, backed by
   Lock API locks and transactions for concurrent workers.
4. **Never close jobs on uncertain data.** Only complete, trusted, full snapshots reconcile, with
   a grace period and a missing-ratio circuit breaker ([synchronization.md](synchronization.md)).
5. **Configuration in Git, secrets in the environment.** Config stores credential *references*.
6. **Separate workloads.** Web pods, queue workers, CronJobs and a one-off deploy Job.
