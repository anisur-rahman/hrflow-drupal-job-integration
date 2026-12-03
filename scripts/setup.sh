#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
if [[ -e composer.json ]]; then echo 'Existing Composer project; refusing to overwrite'; exit 1; fi
# Scaffold in a separate directory to avoid Composer nonempty-directory errors.
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
composer create-project 'drupal/recommended-project:^11' "$tmp/site" --no-install
cp -Rn "$tmp/site/." .
ddev config --project-type=drupal11 --docroot=web --php-version=8.3
ddev start
ddev composer install
ddev composer require drush/drush
ddev drush site:install standard --site-name='HRFlow Career Connect' -y
ddev drush en hrflow_jobs -y
ddev drush cr
ddev launch /careers/jobs
