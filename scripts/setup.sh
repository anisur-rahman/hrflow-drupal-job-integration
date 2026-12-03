#!/usr/bin/env bash
# Reproducible local installation of HRFlow Career Connect.
#
# Installs Drupal from the exported configuration (config/sync), seeds
# canonical taxonomy terms and fictional demo content, and imports jobs
# from the mock recruitment API.
#
# WARNING: replaces the local DDEV database. Usage: scripts/setup.sh [--no-import]
set -euo pipefail
cd "$(dirname "$0")/.."

IMPORT=1
[[ "${1:-}" == "--no-import" ]] && IMPORT=0

command -v ddev >/dev/null || { echo "DDEV is required: https://ddev.com"; exit 1; }

echo "==> Starting DDEV (web, db, mockapi, redis, solr, mailpit)"
ddev start
ddev composer install --no-interaction

echo "==> Installing Drupal from config/sync"
mkdir -p private/default
# Redis survives database drops; clear it so no stale cache leaks into the new site.
ddev redis-cli FLUSHALL >/dev/null 2>&1 || true
ddev drush site:install --existing-config --account-name=admin --account-pass=admin -y
ddev redis-cli FLUSHALL >/dev/null 2>&1 || true
ddev drush cache:rebuild

echo "==> Solr configset (skipped when Solr is unavailable)"
ddev drush solr-upload-conf hrflow_solr --numShards=1 >/dev/null 2>&1 && echo "Solr configset uploaded" || echo "Solr not available: using the database search backend"

echo "==> Demo content (fictional) and local demo accounts"
ddev drush hrflow:jobs:seed-terms
ddev drush hrflow:site:seed --users

if [[ $IMPORT -eq 1 ]]; then
  echo "==> Importing jobs from the mock API"
  scripts/import-jobs.sh
fi

echo
echo "Done. Site: https://hrflow-career-connect.ddev.site"
echo "Admin login link: $(ddev drush uli --no-browser 2>/dev/null)"
echo "Demo accounts (local only): jobseeker / demo-jobseeker, operator / demo-operator, ..."
