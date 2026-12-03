# Search API, Solr and Facets

Module `hrflow_job_search_api` creates:
- server `hrflow_database` (Search API DB backend) — default, always works;
- server `hrflow_solr` (SolrCloud, basic auth) — used when `HRFLOW_SEARCH_BACKEND=solr`;
- index `hrflow_jobs` (Job Listing nodes): title (boost 8), skills (5), organization (3),
  locations (2), description, plus string/date/decimal fields for facets and sorting;
- View `hrflow_job_search` at `/careers/search`: full-text (`keys`), relevance / newest / salary
  sorts, Facets 3 exposed filters (category, work arrangement, employment type, organization,
  state, skills, clearance, source) rendered by Better Exposed Filters.

## Keeping public results correct
- Processors: entity status, content access, **`hrflow_active_job`** (custom; excludes closed,
  expired, archived and past-closing jobs), HTML filter, ignore case, tokenizer, stopwords.
- `index_directly: true`: when the pipeline expires or closes a job it is removed from the index
  in the same request.

## Switching backends
Exported config always points the index at the database server, so a site without Solr works.
`settings.php` overrides it at runtime:
```php
if (getenv('HRFLOW_SEARCH_BACKEND') === 'solr') {
  $config['search_api.server.hrflow_solr']['status'] = TRUE;
  $config['search_api.index.hrflow_jobs']['server'] = 'hrflow_solr';
}
// SOLR_HOST / SOLR_PASSWORD injected from the environment, never exported.
```
DDEV sets `HRFLOW_SEARCH_BACKEND=solr`. Upload the configset once per collection:
`ddev drush solr-upload-conf hrflow_solr --numShards=1`, then `ddev drush search-api:index`.

Verified locally: `/careers/search?keys=drupal` returns 13 jobs on both the database and Solr
backends; `machine learning` returns 8; facets narrow results (e.g. kubernetes + Remote → 6).

## Synonyms and autocomplete
- Solr: add synonyms to the collection's `synonyms_en.txt` (managed by search_api_solr).
- Database backend / Views keyword filter: `hrflow_job_search.settings:synonyms`.
- Autocomplete: `/careers/autocomplete?q=` (titles, skills, organizations, categories),
  used by an accessible ARIA combobox on keyword inputs.
