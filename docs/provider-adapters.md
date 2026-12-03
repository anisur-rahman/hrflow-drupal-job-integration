# Provider adapters

```mermaid
classDiagram
  class JobProviderInterface {
    +setProvider(JobProviderConfigInterface)
    +fetch(FetchContext) Generator
    +readFile(path) Generator
    +mapRecord(raw) array
    +testConnection() ConnectionTestResult
    +supportsIncremental() bool
  }
  class AbstractJobProvider
  class AbstractHttpJobProvider {
    #firstPageQuery()
    #extractRecords()
    #nextPage()
  }
  JobProviderInterface <|.. AbstractJobProvider
  AbstractJobProvider <|-- AbstractHttpJobProvider
  AbstractHttpJobProvider <|-- UsaJobsProvider
  AbstractHttpJobProvider <|-- WorkdayProvider
  AbstractHttpJobProvider <|-- GreenhouseProvider
  AbstractHttpJobProvider <|-- LeverProvider
  AbstractHttpJobProvider <|-- TaleoProvider
  AbstractHttpJobProvider <|-- InternalHrProvider
  AbstractHttpJobProvider <|-- SharePointJobProvider
  AbstractJobProvider <|-- SftpJsonProvider
  AbstractJobProvider <|-- S3JsonProvider
  AbstractJobProvider <|-- CsvJobProvider
  JobProviderManager ..> JobProviderInterface : discovers #[JobProvider]
  JobProviderConfig --> JobProviderInterface : plugin + settings
```

| Plugin | Transport / auth | Pagination | Notable formats |
| --- | --- | --- | --- |
| `usajobs` | HTTP, API key | page/per_page, incremental `updated_since` | nested location, salary object |
| `workday` | HTTP, OAuth 2.0 | offset/limit | relative `externalPath`, m/d/Y deadlines, Hourly/Annual |
| `greenhouse` | HTTP, public | `Link: rel="next"` | HTML-escaped content, metadata name/value pairs, salary text |
| `lever` | HTTP, public | skip/limit + `hasNext` | epoch milliseconds, list sections, salary intervals |
| `taleo` | HTTP, Basic | start/pageSize | `US-VA-Arlington` locations, "250,000.00" strings, offsets |
| `internal_hr` | HTTP, OAuth 2.0 | cursor, incremental | d-m-Y dates, EUR, hourly pay |
| `sharepoint` | Microsoft Graph, OAuth 2.0 | `@odata.nextLink` | list item `fields`, hyperlink objects |
| `sftp_json` | SFTP (host key required) or private inbox | per file | snapshot vs incremental `feed_type`, "$65-$80/hr" |
| `s3_json` | AWS SDK (IAM role) | single object, ETag | PascalCase, epoch seconds, "GBP 55000-70000 per annum" |
| `csv` | HTTP download or private file | single file | legacy codes (FT/PT, A/H, A/C status) |

**Contracts:** every adapter is written against the fictional fixtures in `data/`. They are *not*
claims about real provider APIs. Enabling a non-local provider requires ticking
"contract verified" on the provider form, after mapping the real, documented response.

## Adding a provider
1. Create `src/Plugin/JobProvider/AcmeProvider.php` with `#[JobProvider(id: 'acme', ...)]`,
   extending `AbstractHttpJobProvider` (implement 3 pagination methods + `mapRecord()`) or
   `AbstractJobProvider` for files.
2. Add a provider at `/admin/hrflow/jobs/sources/add` (or a config YAML) choosing the plugin,
   base URL (must be allowlisted), auth references and schedule.
3. Add a fixture and a kernel test. The normalizer, validator, queue, importer, reconciliation,
   dashboard and API need no changes.

Per-provider `field_mapping` overrides (e.g. `title|fields.JobTitle`) handle simple schema drift
without code.
