<?php

// phpcs:ignoreFile

/**
 * @file
 * HRFlow Career Connect settings shared by every environment.
 *
 * Environment specific values come from environment variables so that no
 * credentials are committed. Local development values are provided by DDEV
 * (settings.ddev.php); production values come from Kubernetes Secrets that
 * are synchronised from AWS Secrets Manager.
 */

$databases = [];

$settings['config_sync_directory'] = '../config/sync';
// Raw import files, uploads and integration logs live outside the web root.
$settings['file_private_path'] = getenv('HRFLOW_PRIVATE_PATH') ?: dirname(DRUPAL_ROOT) . '/private/' . basename($site_path);
$settings['file_temp_path'] = getenv('HRFLOW_TMP_PATH') ?: '/tmp';

$settings['hash_salt'] = getenv('DRUPAL_HASH_SALT') ?: '';
$settings['update_free_access'] = FALSE;
$settings['container_yamls'][] = $app_root . '/' . $site_path . '/services.yml';
$settings['file_scan_ignore_directories'] = ['node_modules', 'bower_components'];
$settings['entity_update_batch_size'] = 50;
$settings['entity_update_backup'] = TRUE;
$settings['state_cache'] = TRUE;
$settings['migrate_node_migrate_type_classic'] = FALSE;
$settings['skip_permissions_hardening'] = getenv('HRFLOW_ENV') === 'local';

// Production database (ignored under DDEV, which defines its own).
if (getenv('DRUPAL_DB_HOST')) {
  $databases['default']['default'] = [
    'driver' => 'mysql',
    'host' => getenv('DRUPAL_DB_HOST'),
    'port' => getenv('DRUPAL_DB_PORT') ?: '3306',
    'database' => getenv('DRUPAL_DB_NAME'),
    'username' => getenv('DRUPAL_DB_USER'),
    'password' => getenv('DRUPAL_DB_PASSWORD'),
    'prefix' => '',
    'collation' => 'utf8mb4_general_ci',
    'init_commands' => ['isolation_level' => 'SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED'],
  ];
}

if ($patterns = getenv('DRUPAL_TRUSTED_HOSTS')) {
  $settings['trusted_host_patterns'] = array_filter(array_map('trim', explode(',', $patterns)));
}
if (getenv('DRUPAL_REVERSE_PROXY') === 'true') {
  $settings['reverse_proxy'] = TRUE;
  $settings['reverse_proxy_addresses'] = array_filter(explode(',', getenv('DRUPAL_REVERSE_PROXY_ADDRESSES') ?: ''));
}

/*
 * HRFlow integration hard limits. These cannot be changed from the admin UI;
 * they are the outer boundary for provider endpoints configured in Drupal.
 * HRFLOW_ALLOWED_PROVIDER_HOSTS is a comma separated host allowlist.
 */
$settings['hrflow_allowed_provider_hosts'] = array_filter(array_map('trim', explode(',',
  getenv('HRFLOW_ALLOWED_PROVIDER_HOSTS') ?: 'mockapi,localhost')));
$settings['hrflow_allow_insecure_http_hosts'] = array_filter(array_map('trim', explode(',',
  getenv('HRFLOW_ALLOW_INSECURE_HTTP_HOSTS') ?: (getenv('HRFLOW_ENV') === 'local' ? 'mockapi' : ''))));
$settings['hrflow_environment'] = getenv('HRFLOW_ENV') ?: 'production';

// Redis outside DDEV (ElastiCache in AWS).
if (getenv('REDIS_HOST') && !getenv('IS_DDEV_PROJECT') && extension_loaded('redis') && file_exists($app_root . '/modules/contrib/redis/redis.services.yml')) {
  $settings['redis.connection']['interface'] = 'PhpRedis';
  $settings['redis.connection']['host'] = getenv('REDIS_HOST');
  $settings['redis.connection']['port'] = getenv('REDIS_PORT') ?: 6379;
  if (getenv('REDIS_PASSWORD')) {
    $settings['redis.connection']['password'] = getenv('REDIS_PASSWORD');
  }
  $settings['cache']['default'] = 'cache.backend.redis';
  $settings['container_yamls'][] = 'modules/contrib/redis/example.services.yml';
}
// Search backend: exported config uses the database server so a site
// without Solr always works. HRFLOW_SEARCH_BACKEND=solr switches the index
// to Solr; the password is injected here and never exported.
if (getenv('HRFLOW_SEARCH_BACKEND') === 'solr') {
  $config['search_api.server.hrflow_solr']['status'] = TRUE;
  $config['search_api.index.hrflow_jobs']['server'] = 'hrflow_solr';
}
if (getenv('SOLR_HOST')) {
  $config['search_api.server.hrflow_solr']['backend_config']['connector_config']['host'] = getenv('SOLR_HOST');
}
if (getenv('SOLR_PASSWORD')) {
  $config['search_api.server.hrflow_solr']['backend_config']['connector_config']['password'] = getenv('SOLR_PASSWORD');
}

// Each multisite gets its own cache namespace so cached data never leaks.
$settings['cache_prefix'] = 'hrflow_' . basename($site_path) . '_';

// Automatically generated include for settings managed by ddev.
if (getenv('IS_DDEV_PROJECT') == 'true' && file_exists(__DIR__ . '/settings.ddev.php')) {
  include __DIR__ . '/settings.ddev.php';
}
if (getenv('IS_DDEV_PROJECT') == 'true' && file_exists(__DIR__ . '/settings.ddev.redis.php')) {
  include __DIR__ . '/settings.ddev.redis.php';
}
if (file_exists($app_root . '/' . $site_path . '/settings.local.php')) {
  include $app_root . '/' . $site_path . '/settings.local.php';
}
