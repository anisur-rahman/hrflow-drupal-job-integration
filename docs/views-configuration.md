# Views configuration

View `hrflow_job_listings` (config: `config/sync/views.view.hrflow_job_listings.yml`) is the primary
public display mechanism. Rows render the Job Listing **teaser** view mode, themed as a USWDS job card.

| Display | Type | Path / placement | Filter specifics |
| --- | --- | --- | --- |
| page_all | Page | /careers/jobs | all exposed filters, AJAX |
| page_featured | Page | /careers/featured-jobs | featured = 1 |
| page_latest | Page | /careers/latest-jobs | posted in the last 14 days |
| page_remote / page_hybrid | Page | /careers/remote-jobs, /careers/hybrid-jobs | work arrangement key |
| page_government | Page | /careers/government-jobs | category `government` |
| page_it, page_drupal, page_ai, page_cyber, page_devops | Page | /careers/{it,drupal,ai,cybersecurity,devops}-jobs | category key |
| page_department / page_organization / page_location | Page | /careers/department/%, /careers/organization/%, /careers/location/% | contextual filter on term name (relationship), dashes → spaces |
| block_featured / block_latest | Block | homepage (Layout Builder) | 3 / 5 items, "View all" |
| block_related | Block | job details page | contextual: categories of the current node, excludes current node |
| rest_export | REST export | /api/v1/jobs/export?_format=json | public fields only |
| feed_rss | Feed | /careers/jobs/rss | attached to page_all |

Common settings: published + Job Listing + **active job** filter, full pager (10), exposed sorts
(newest, oldest, highest salary, closing soonest), result count and active-filter summary in the
header, custom empty message, tag-based caching, `access content` permission, Better Exposed
Filters (checkboxes for employment type and work arrangement; secondary "More filters").

## Custom Views plugins (`hrflow_job_search`)
| Plugin | Why core Views was not enough |
| --- | --- |
| `hrflow_keyword` filter | Search title, body, organization, skills, categories and departments with AND-of-OR semantics and synonym expansion (`k8s` → `kubernetes`) |
| `hrflow_salary_range` filter | Compares normalized annual USD values so hourly and foreign-currency salaries filter correctly (range overlap) |
| `hrflow_active_job` filter | Lifecycle status + closing date checked at query time (cache max-age 15 min) |
| `hrflow_term_key` filter | Filter by canonical term keys, portable across environments/multisites (term IDs are not) |
| `hrflow_posted_within` filter | "Posted in last N days" / "Closes within N days" |
| `hrflow_active_filters` area | Removable filter chips; links built from the display path so they work after AJAX |
| `hrflow_salary` field | Formatted salary with currency and period |

## Rendering

```mermaid
flowchart LR
  REQ[GET /careers/jobs?keywords=drupal] --> VIEW[View page_all]
  VIEW --> QRY[SQL query: base filters + exposed filters + sort + pager]
  QRY --> CACHE{Views tag cache<br/>node_list:job_listing}
  CACHE --> ROWS[entity:node rows, teaser view mode]
  ROWS --> TPL[node--job-listing--teaser.html.twig → SDC job-card]
  VIEW --> EXP[views-exposed-form → SDC filter-sidebar]
  TPL & EXP --> PAGE[views-view--hrflow-job-listings.html.twig<br/>aria-live results region]
```
AJAX filtering keeps the URL in sync (`history.pushState`) and announces result counts with
`Drupal.announce()`, so state is bookmarkable and screen-reader friendly.
