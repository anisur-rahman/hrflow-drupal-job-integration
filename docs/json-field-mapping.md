# JSON field mapping

Every adapter maps raw records to the same intermediate shape; `JobNormalizer` then produces the
canonical model defined in `hrflow_job_import/schema/canonical-job.schema.json`.

| Canonical | USAJOBS fixture | Workday | Greenhouse | Lever | Taleo | Internal HR | SharePoint |
| --- | --- | --- | --- | --- | --- | --- | --- |
| external_id | job_id | requisitionId | id | id | contestNumber | ref | fields.JobCode |
| title | title | jobTitle | title | text | title | position.title | fields.Title |
| organization | agency | companyName | company_name | company | organization.name | org.name | fields.Agency |
| department | department | jobFamily | departments[0].name | categories.team | department | org.division | fields.Department |
| locations | location + additional_locations | locationName + additionalLocations | offices[].location | categories.allLocations + country | primaryLocation + otherLocations | place | fields.Location |
| salary | salary{minimum,maximum,currency,period} | compensation{min,max,frequency} | metadata "Salary Range" (text) | salaryRange{interval} | min/maxSalary strings + salaryBasis | pay{amount_from,amount_to,unit,ccy} | SalaryMin/Max/Period |
| posted | posted_date (Y-m-d) | datePosted | first_published (ISO) | createdAt (epoch ms) | openDate (ISO + offset) | dates.opened (d-m-Y) | PostingDate (UTC) |
| closing | closing_date | applicationDeadline (m/d/Y) | metadata "Application Deadline" | – | unpostingDate | dates.closes | ExpiryDate |
| apply_url | apply_url | careerSiteUrl + externalPath | absolute_url | applyUrl/hostedUrl | url | link | fields.ApplyLink.Url |
| status | status | postingStatus | – (listed = open) | – | status Posted/Unposted | state ACTIVE | fields.Status |

## Canonical model → Drupal fields

| Canonical | Field | Notes |
| --- | --- | --- |
| title | title | ≤255 chars |
| external_id / provider_id | field_external_id / field_provider_id | identity |
| source | field_job_source | taxonomy (fixed canonical keys) |
| organization, department, categories, skills, experience_level, employment_type, work_arrangement, security_clearance | taxonomy reference fields | resolved through `TaxonomyResolver` (canonical key → synonyms → create with lock) |
| description, responsibilities, qualifications | body, field_responsibilities, field_required_qualifications, field_preferred_qualifications | sanitized; `job_restricted_html` format |
| locations[0] | field_city, field_state, field_country, field_zip_code | primary location |
| locations[*] | field_locations | display strings |
| salary.min/max/currency/period | field_salary_min/max, field_currency, field_salary_period | as published |
| salary.annual_min_usd/max_usd | field_salary_annual_min/max | calculated, used only for filtering/sorting |
| posted_date | field_posted_date | date |
| closing_at | field_closing_date | UTC datetime of local end-of-day |
| source_updated_at | field_source_updated | |
| apply_url | field_apply_url | validated HTTPS link |
| (pipeline) | field_job_status, field_checksum, field_sync_run_id, field_last_sync, field_last_seen | internal, hidden from the public |

## Normalization rules
- **Dates:** `Y-m-d`, `m/d/Y`, `d-m-Y`, `F j, Y`, ISO-8601 with offset, epoch seconds/milliseconds.
  Naive dates use the provider time zone; closing dates close at 23:59:59 local time.
- **Salary:** structured or free text ("$85K-$110K", "$65-$80/hr", "GBP 55000-70000 per annum").
  Annual USD = amount × annualization (hour 2080, day 260, week 52, month 12) × configured rate.
- **Locations:** "City, ST", "City, State Name", "US-VA-Arlington", structured objects; states → USPS
  codes; countries → ISO-like keys.
- **Taxonomy:** case, whitespace and separators are folded; synonyms map "Full-time", "FULL_TIME",
  "fulltime", "FT" → `full_time`.
