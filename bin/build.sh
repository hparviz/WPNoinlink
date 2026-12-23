#!/usr/bin/env bash
# Builds the two editions of the plugin from the current commit:
#   dist/wpnoinlink.zip                  GitHub edition (updates itself from GitHub releases)
#   dist/noinlink.zip                    WordPress.org edition "Noinlink" (no self-updater, updates from WordPress.org)
#   dist/noinlink-fa_IR.po               its Persian translation, to import on translate.wordpress.org
# Files marked export-ignore in .gitattributes (tests, README, screenshots) and the repository-only files
# listed below (workflows, security policy, coding-standard rules) are left out.
set -euo pipefail
cd "$(dirname "$0")/.."

# The README is written from the guide; both must say the same.
python3 bin/readme-from-guide.py --check

rm -rf dist && mkdir -p dist/work
git archive --format=tar --prefix=wpnoinlink/ HEAD | tar -x -C dist/work
# Kept out of .gitattributes on purpose: OpenSSF Scorecard reads the repository from a GitHub
# tarball, which honours export-ignore, so these files must stay in the archive.
(cd dist/work/wpnoinlink && rm -rf .github SECURITY.md CONTRIBUTING.md .phpcs.xml.dist)

# GitHub edition: as it is in the repository.
(cd dist/work && zip -qr ../wpnoinlink.zip wpnoinlink)

# WordPress.org edition: no self-updater (WordPress.org does not allow updates from elsewhere),
# and named "Noinlink" with slug and text domain "noinlink" ("wp" is not allowed in a name or slug).
rm dist/work/wpnoinlink/includes/class-wpnl-updater.php
sed -i.bak '/^ \* Update URI:/d' dist/work/wpnoinlink/wpnoinlink.php && rm dist/work/wpnoinlink/wpnoinlink.php.bak
mv dist/work/wpnoinlink dist/work/noinlink
python3 bin/wporg-edition.py dist/work/noinlink dist
(cd dist/work && zip -qr ../noinlink.zip noinlink)

rm -rf dist/work
ls -l dist
