#!/usr/bin/env bash
# Synchronize every enabled provider and import the queued jobs.
# Usage: scripts/import-jobs.sh [--source=<provider>] [--dry-run]
set -euo pipefail
cd "$(dirname "$0")/.."
# Simulate the agency SFTP drop: copy the fixture into the private inbox.
mkdir -p private/default/hrflow/inbox/sftp_talentbridge
cp data/sftp/talentbridge-jobs.json private/default/hrflow/inbox/sftp_talentbridge/
ddev drush hrflow:jobs:sync --process --format=table "$@"
ddev drush pathauto:aliases-generate create canonical_entities:node >/dev/null 2>&1 || true
ddev drush search-api:index >/dev/null 2>&1 || true
ddev drush hrflow:jobs:status
