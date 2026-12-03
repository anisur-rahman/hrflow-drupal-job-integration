# Content model

## Job Listing (`job_listing`)
38 fields plus title: identity (external ID, source, provider feed), organization, department,
categories, description (body), responsibilities, required/preferred qualifications, skills,
education, experience level, city/state/country/ZIP, all locations, published salary
(min/max/currency/period) and normalized annual USD salary, employment type, work arrangement,
security clearance, posted and closing dates, application URL, employer logo (media), featured,
lifecycle status, last synchronized, last seen, source updated, checksum and run ID.
Integration fields are hidden from users without *View job integration fields*
(`hook_entity_field_access`), including in JSON:API/REST serialization.

## Vocabularies
Job Sources, Organizations, Departments, Job Categories, Employment Types, Security Clearances,
Technical Skills, States, Countries, Experience Levels, Work Arrangements. Each has
`field_canonical_key` and `field_synonyms`; canonical terms and synonyms are defined in
`hrflow_job_core.canonical_terms.yml`.

## Job lifecycle

```mermaid
stateDiagram-v2
  [*] --> Imported: record fetched
  Imported --> Validated: normalized + schema/business rules
  Imported --> Quarantined: invalid
  Validated --> Published: new job saved
  Published --> Updated: checksum changed
  Updated --> Updated: further changes
  Published --> Closed: provider status closed / missing after grace period
  Updated --> Closed
  Published --> Expired: closing date passed (provider time zone)
  Updated --> Expired
  Closed --> Published: reappears in feed
  Closed --> Archived: editor / duplicate review
  Expired --> Archived
  Validated --> Failed: retries exhausted (dead letter)
```
Published and Updated are public; Closed, Expired, Archived are unpublished but kept for reporting.

## Other content
- **Basic page** (`page`): Paragraph sections — text section, FAQ item (USWDS accordion), resource link, call to action.
- **Landing page** (`landing_page`): Layout Builder with per-node overrides (homepage).
- **Demo job** (`demo_job`): isolated target for Migrate/Feeds demonstrations.
- **Employer logo** media type.
