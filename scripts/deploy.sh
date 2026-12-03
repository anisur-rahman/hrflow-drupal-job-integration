#!/usr/bin/env bash
# Controlled deployment steps, run ONCE per release (never from every pod).
# In Kubernetes this runs as the Helm pre-upgrade Job (drush deploy).
#   1. maintenance mode  2. database updates  3. config import
#   4. deploy hooks      5. cache rebuild     6. search reindex check
set -euo pipefail
DRUSH=${DRUSH:-vendor/bin/drush}
$DRUSH state:set system.maintenance_mode 1 --input-format=integer
# drush deploy = updatedb + config:import + cache:rebuild + deploy:hook
$DRUSH deploy -y
$DRUSH search-api:index --batch-size=200 || true
$DRUSH state:set system.maintenance_mode 0 --input-format=integer
$DRUSH cache:rebuild
echo "Deployment complete"
