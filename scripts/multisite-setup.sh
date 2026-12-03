#!/usr/bin/env bash
# Installs the Federal and Commercial demo sites (separate databases).
# Usage: scripts/multisite-setup.sh
set -euo pipefail
cd "$(dirname "$0")/.."
ddev restart
for site in federal commercial; do
  uri="https://$site.hrflow-career-connect.ddev.site"
  echo "==> $site ($uri)"
  ddev mysql -uroot -proot -e "CREATE DATABASE IF NOT EXISTS $site; GRANT ALL ON $site.* TO 'db'@'%';"
  mkdir -p "private/$site/hrflow/inbox/sftp_talentbridge"
  ddev drush -l "$uri" site:install --existing-config --sites-subdir="$site" --account-name=admin --account-pass=admin -y
  ddev drush -l "$uri" cache:rebuild
  ddev drush -l "$uri" hrflow:jobs:seed-terms
  ddev drush -l "$uri" hrflow:site:seed
  cp data/sftp/talentbridge-jobs.json "private/$site/hrflow/inbox/sftp_talentbridge/"
  ddev drush -l "$uri" hrflow:jobs:sync --process --format=csv
  ddev drush -l "$uri" pathauto:aliases-generate create canonical_entities:node >/dev/null 2>&1 || true
done
