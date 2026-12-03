<?php

// phpcs:ignoreFile

/**
 * @file
 * Federal Careers Portal (multisite). Shares code and config/sync with the
 * default site; differs only through the overrides below.
 */

include $app_root . '/sites/default/settings.php';

// Separate database (DDEV: "federal" on the shared db server; production:
// HRFLOW_FEDERAL_DB_NAME on the same or a dedicated RDS instance).
$databases['default']['default']['database'] = getenv('HRFLOW_FEDERAL_DB_NAME') ?: 'federal';
if (getenv('HRFLOW_ENV') === 'local') {
  $settings['hash_salt'] = hash('sha256', 'hrflow-local-' . $site_path);
}

$config['system.site']['name'] = 'Federal Careers Portal';
$config['system.site']['slogan'] = 'Federal agency jobs from USAJOBS, Taleo, SharePoint and internal HR';

// Only federal recruitment feeds run on this site.
foreach (['usajobs_federal', 'taleo_agencies', 'sharepoint_hr', 'internal_hr'] as $id) {
  $config["hrflow_job_import.provider.$id"]['status'] = TRUE;
}
foreach (['workday_hrflow', 'greenhouse_enterprise', 'lever_fabrikam', 's3_fabrikam', 'sftp_talentbridge', 'legacy_csv'] as $id) {
  $config["hrflow_job_import.provider.$id"]['status'] = FALSE;
}

// Separate Solr collection when Solr is used.
$config['search_api.server.hrflow_solr']['backend_config']['connector_config']['core'] = 'hrflow_federal';
