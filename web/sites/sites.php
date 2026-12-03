<?php

// phpcs:ignoreFile

/**
 * @file
 * Multisite mapping. Each site has its own database, files, private path,
 * cache prefix, providers and search index; code and base config are shared.
 */

$sites = [
  'federal.hrflow-career-connect.ddev.site' => 'federal',
  'commercial.hrflow-career-connect.ddev.site' => 'commercial',
];
// Production hostnames are added through the HRFLOW_MULTISITE_HOSTS
// environment variable as "host=site,host=site".
foreach (array_filter(explode(',', (string) getenv('HRFLOW_MULTISITE_HOSTS'))) as $pair) {
  [$host, $site] = array_map('trim', explode('=', $pair, 2)) + [1 => ''];
  if ($host !== '' && preg_match('/^[a-z0-9_]+$/', $site)) {
    $sites[$host] = $site;
  }
}
