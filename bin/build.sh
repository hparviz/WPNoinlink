#!/usr/bin/env bash
# Builds the two editions of the plugin from the current commit:
#   dist/wpnoinlink.zip                  GitHub edition (updates itself from GitHub releases)
#   dist/wpnoinlink-wordpress-org.zip    WordPress.org edition (no self-updater, updates from WordPress.org)
# Files marked export-ignore in .gitattributes (tests, workflows, README, screenshots) are left out.
set -euo pipefail
cd "$(dirname "$0")/.."

rm -rf dist && mkdir -p dist/work
git archive --format=tar --prefix=wpnoinlink/ HEAD | tar -x -C dist/work

# GitHub edition: as it is in the repository.
(cd dist/work && zip -qr ../wpnoinlink.zip wpnoinlink)

# WordPress.org edition: WordPress.org does not allow a plugin to update itself from elsewhere.
rm dist/work/wpnoinlink/includes/class-wpnl-updater.php
sed -i.bak '/^ \* Update URI:/d' dist/work/wpnoinlink/wpnoinlink.php && rm dist/work/wpnoinlink/wpnoinlink.php.bak
(cd dist/work && zip -qr ../wpnoinlink-wordpress-org.zip wpnoinlink)

rm -rf dist/work
ls -l dist
