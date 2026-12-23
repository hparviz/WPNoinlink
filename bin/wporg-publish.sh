#!/usr/bin/env bash
# Puts a released noinlink.zip and the pictures of .wordpress-org/ into the WordPress.org SVN repository.
#   bash bin/wporg-publish.sh <noinlink.zip> <version> check|publish
# "check" only shows what would change. "publish" needs SVN_USERNAME and SVN_PASSWORD.
# Run by .github/workflows/wordpress-org.yml. SVN_URL: another repository, for tests.
set -euo pipefail
ZIP=$(realpath "$1") VERSION=$2 MODE=$3
ASSETS=$(realpath "$(dirname "$0")/../.wordpress-org")
SVN_URL=${SVN_URL:-https://plugins.svn.wordpress.org/noinlink}
fail() { echo "ERROR: $*" >&2; exit 1; }

[[ $VERSION =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || fail "not a version: $VERSION"
[[ $MODE == check || $MODE == publish ]] || fail "not a mode: $MODE"
if [[ $MODE == publish ]]; then
	[[ -n ${SVN_USERNAME:-} && -n ${SVN_PASSWORD:-} ]] || fail "SVN_USERNAME or SVN_PASSWORD is missing in the repository secrets"
fi

WORK=$(mktemp -d)
trap 'rm -rf "$WORK"' EXIT
unzip -q "$ZIP" -d "$WORK/zip"
NEW="$WORK/zip/noinlink"

# The zip must be the WordPress.org edition of exactly this version.
[[ -f $NEW/noinlink.php ]] || fail "noinlink.php is not in the zip"
[[ ! -e $NEW/includes/class-wpnl-updater.php ]] || fail "this is the GitHub edition (it has the self-updater)"
HEADER=$(grep -m1 -E '^ \* Version:' "$NEW/noinlink.php" | awk '{print $NF}')
STABLE=$(grep -m1 '^Stable tag:' "$NEW/readme.txt" | awk '{print $NF}')
[[ $HEADER == "$VERSION" && $STABLE == "$VERSION" ]] || fail "version $VERSION, but header $HEADER and stable tag $STABLE"

svn checkout -q --non-interactive --depth immediates "$SVN_URL" "$WORK/svn"
cd "$WORK/svn"
svn update -q --non-interactive --set-depth infinity trunk assets
svn update -q --non-interactive --set-depth immediates tags

# Make a folder of the working copy equal to another folder.
mirror() {
	rsync -rc --delete --exclude=.svn "$1/" "$2/"
	svn add -q --force --no-ignore "$2"
	svn status "$2" | sed -n 's/^!  *//p' | while IFS= read -r f; do svn rm -q "$f"; done
}

mirror "$ASSETS" assets
find assets -name '*.png' -exec svn propset -q svn:mime-type image/png {} +
if [[ -d tags/$VERSION ]]; then
	# A published version never changes; only the pictures of the plugin page can.
	echo "Version $VERSION is already on WordPress.org: only the pictures are compared."
	MESSAGE="Update the pictures of the plugin page"
else
	mirror "$NEW" trunk
	svn cp -q trunk "tags/$VERSION"
	diff -r --exclude=.svn "$NEW" "tags/$VERSION"
	MESSAGE="Release $VERSION"
fi

echo "== Changes =="
svn status
if [[ -z $(svn status) ]]; then
	echo "Nothing to change."
elif [[ $MODE == check ]]; then
	echo "Check only: nothing was sent to WordPress.org."
else
	printf '%s' "$SVN_PASSWORD" | svn commit --non-interactive --no-auth-cache --username "$SVN_USERNAME" --password-from-stdin -m "$MESSAGE"
	echo "Sent to WordPress.org: $MESSAGE"
fi
