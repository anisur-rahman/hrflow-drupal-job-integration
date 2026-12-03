# HRFlow Career Connect
Drupal 11 reference implementation for importing three fictional recruitment JSON formats into nodes and displaying them with Drupal Views.

## Mac setup
Prerequisites: Docker Desktop running, DDEV, host Composer, Python 3, VS Code. Extract the ZIP and open Terminal in the project directory. Run `bash scripts/setup.sh` (fresh local database only). The script scaffolds Drupal core, installs dependencies and enables the module. It is intentionally not an upgrade script.

Terminal 1 (project root):
```sh
python3 -m venv .venv
source .venv/bin/activate
pip install -r mock-api/requirements.txt
cd mock-api
python -m uvicorn app:app --host 0.0.0.0 --port 8000
```
Use only on a trusted local network; this mock API has no authentication.

Terminal 2 (project root):
```sh
ddev drush php:script /var/www/html/scripts/sync.php
ddev drush queue:run hrflow_jobs
ddev launch /careers/jobs
ddev drush uli
```
Expected: 12 fictional jobs. The View has exposed title, location, department, work arrangement and source filters. Inspect it at `/admin/structure/views/view/hrflow_jobs`. Edit the JSON fixtures and repeat the two import commands to update existing nodes. Repeating unchanged feeds should not create duplicates. Set status to `closed` to unpublish a record; run `ddev drush cron` to expire dated records (UTC date policy). Missing records are deliberately retained. Application URLs are placeholders.

## Architecture
Mock FastAPI -> JSON -> Drush ingestion script -> Drupal Queue API -> validated importer -> Job Listing nodes -> Views. Module install configuration creates fields, displays and a View. The importer uses source + external ID, a Drupal lock and a checksum. Invalid records are logged and discarded; unexpected exceptions propagate to the queue runner. See `/admin/reports/dblog` if Database Logging is enabled.

## Verification checklist
1. Import all feeds: expect 12 nodes.
2. Import again: expect 12 nodes, unchanged logs.
3. Change one title in a fixture: expect one updated node.
4. Set one status to closed: expect 11 published nodes.
5. Test keyword/location filters and anonymous access.
6. Set invalid HTTPS URL: expect error log and no new node.
7. Stop mock API: existing nodes must remain intact.
8. Set closing date in the past and run cron: job becomes unpublished.

## Scope and limitations
This is a starter implementation, not a production release. Provider schemas are fictional. No real provider credentials, automatic feed scheduler, SFTP/S3, Solr, Redis, USWDS theme, admin dashboard, durable dead-letter queue, database uniqueness constraint, snapshot reconciliation or AWS deployment is included. Feed fetching uses a trusted environment variable and is intended for local development only. Drupal integration and Views configuration require runtime testing. PHP syntax and fixture parsing were checked in the build environment; Docker/Drupal were unavailable. Do not deploy publicly before security review and integration testing.
