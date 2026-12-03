<?php

// phpcs:ignoreFile

/**
 * @file
 * Commercial Careers Portal (multisite). Shares code and config/sync with
 * the default site; differs only through the overrides below.
 */

include $app_root . '/sites/default/settings.php';

$databases['default']['default']['database'] = getenv('HRFLOW_COMMERCIAL_DB_NAME') ?: 'commercial';
if (getenv('HRFLOW_ENV') === 'local') {
  $settings['hash_salt'] = hash('sha256', 'hrflow-local-' . $site_path);
}

$config['system.site']['name'] = 'Commercial Careers Portal';
$config['system.site']['slogan'] = 'Private-sector jobs from Workday, Greenhouse, Lever and agency feeds';

foreach (['workday_hrflow', 'greenhouse_enterprise', 'lever_fabrikam', 's3_fabrikam', 'sftp_talentbridge', 'legacy_csv'] as $id) {
  $config["hrflow_job_import.provider.$id"]['status'] = TRUE;
}
foreach (['usajobs_federal', 'taleo_agencies', 'sharepoint_hr', 'internal_hr'] as $id) {
  $config["hrflow_job_import.provider.$id"]['status'] = FALSE;
}

$config['search_api.server.hrflow_solr']['backend_config']['connector_config']['core'] = 'hrflow_commercial';
