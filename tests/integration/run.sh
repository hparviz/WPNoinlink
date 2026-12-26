#!/usr/bin/env bash
# Integration tests on real WordPress + WooCommerce (WordPress Playground).
# Usage: tests/integration/run.sh [path to wp-playground-cli]   (default: the one npm ci installs in tests/integration)
set -u
cd "$(dirname "$0")"
ROOT="$(cd ../.. && pwd)"
CLI="${1:-$(pwd)/node_modules/.bin/wp-playground-cli}"
PORT="${WPNL_IT_PORT:-9480}"
URL="http://127.0.0.1:$PORT"
LOG="$(mktemp)"
FAIL=0

# WPNL_IT_WC pins a WooCommerce version (the latest one may need a newer WordPress than WPNL_IT_WP).
BLUEPRINT="$(pwd)/blueprint.json"
if [ -n "${WPNL_IT_WC:-}" ]; then
	BLUEPRINT="$(mktemp -d)/blueprint.json"
	sed 's#{ "resource": "wordpress.org/plugins", "slug": "woocommerce" }#{ "resource": "url", "url": "https://downloads.wordpress.org/plugin/woocommerce.'"$WPNL_IT_WC"'.zip" }#' "$(pwd)/blueprint.json" >"$BLUEPRINT"
	grep -q "woocommerce.$WPNL_IT_WC.zip" "$BLUEPRINT" || { echo "Could not pin WooCommerce $WPNL_IT_WC"; exit 1; }
fi

PID=""
trap '[ -n "$PID" ] && kill $PID 2>/dev/null' EXIT

# Start Playground. A failed download from wordpress.org (WooCommerce) is retried twice.
for ATTEMPT in 1 2 3; do
	"$CLI" server --port="$PORT" ${WPNL_IT_WP:+--wp="$WPNL_IT_WP"} --blueprint="$BLUEPRINT" \
		--mount="$ROOT:/wordpress/wp-content/plugins/wpnoinlink" \
		--mount="$ROOT:/wordpress/wp-content/plugins/wpnl-second" \
		--mount="$(pwd)/mu-plugins:/wordpress/wp-content/mu-plugins" >"$LOG" 2>&1 &
	PID=$!
	# The server answers before the blueprint has finished; "Ready!" comes after the last step.
	for _ in $(seq 1 300); do
		grep -q "Ready!" "$LOG" && break
		kill -0 $PID 2>/dev/null || break
		sleep 2
	done
	grep -q "Ready!" "$LOG" && break
	kill $PID 2>/dev/null
	wait $PID 2>/dev/null
	if [ $ATTEMPT -lt 3 ] && grep -q "Could not download" "$LOG"; then
		echo "Download from wordpress.org failed, retrying ($ATTEMPT)..."
		sleep 20
		continue
	fi
	echo "Playground stopped (a blueprint step failed):"; cat "$LOG"; exit 1
done

check() { # name, condition result (0 = pass), detail
	if [ "$2" -eq 0 ]; then echo "ok   $1"; else echo "FAIL $1 $3"; FAIL=1; fi
}

# The WP-CLI commands (status, test, bgscan, cleanup, exports, clicks, access-log) run as blueprint steps: a failing step stops
# Playground before the server starts, so reaching this line means they passed.
echo "ok   wp wpnl status, test, bgscan, cleanup, exports, clicks and access-log"

# Front end: sorting and cart links are hidden, normal links stay, hidden URLs get noindex.
PAGE="$(curl -sfL "$URL/links/")"
grep -q 'href="[^"]*orderby=price' <<<"$PAGE"; [ $? -ne 0 ]; check "sorting link hidden" $? ""
grep -q 'href="[^"]*add-to-cart' <<<"$PAGE"; [ $? -ne 0 ]; check "cart link hidden" $? ""
grep -q 'data-wpnl="' <<<"$PAGE"; check "hidden links keep data-wpnl" $? ""
grep -q 'href="[^"]*/sample-page/' <<<"$PAGE"; check "normal link untouched" $? ""

# The same page with Elementor active: it switches off the output buffer of WordPress that the plugin uses.
EL="$(curl -sfL "$URL/links/?it_elementor=1")"
grep -q 'content="Elementor' <<<"$EL"; check "elementor: active for this page" $? ""
grep -q 'href="[^"]*orderby=price' <<<"$EL"; [ $? -ne 0 ]; check "elementor: sorting link hidden" $? ""
grep -q 'data-wpnl="' <<<"$EL" && grep -q 'href="[^"]*/sample-page/' <<<"$EL"; check "elementor: converted, normal link untouched" $? ""
grep -c '</html>' <<<"$EL" | grep -qx 1; check "elementor: page printed once" $? ""

SHOP="$(curl -sfL "$URL/shop/?orderby=price")"
grep -qi '<meta name=.robots. content=.[^>]*noindex' <<<"$SHOP"; check "noindex on hidden URL" $? ""
curl -sfI "$URL/shop/?orderby=price" | grep -qi '^x-robots-tag: noindex'; check "X-Robots-Tag on hidden URL" $? ""
curl -sfL "$URL/sample-page/" | grep -qi '<meta name=.robots. content=.[^>]*noindex'; [ $? -ne 0 ]; check "no noindex on normal page" $? ""

# Next / previous page links in <head>: the one to a hidden URL is removed, the other stays.
REL="$(curl -sfL "$URL/links/?it_rel=1")"
grep -q 'rel="next"[^>]*orderby=price' <<<"$REL"; [ $? -ne 0 ]; check "rel next to hidden URL removed" $? ""
grep -q 'rel="prev"[^>]*sample-page' <<<"$REL"; check "rel prev to normal page kept" $? ""

# Front-end AJAX: links in the response are hidden, whether the handler ends with wp_die() or exit.
AJ="$(curl -sf -H "Referer: $URL/shop/" "$URL/wp-admin/admin-ajax.php?action=it_json")"
grep -q 'orderby=price' <<<"$AJ"; [ $? -ne 0 ]; check "ajax json: sorting link hidden" $? "$AJ"
grep -q 'sample-page' <<<"$AJ" && grep -q '"success":true' <<<"$AJ"; check "ajax json: valid, normal link kept" $? "$AJ"
AX="$(curl -sf -H "Referer: $URL/shop/" "$URL/wp-admin/admin-ajax.php?action=it_exit")"
grep -q 'href="/shop/?orderby=price"' <<<"$AX"; [ $? -ne 0 ]; check "ajax exit: sorting link hidden" $? "$AX"
grep -q 'data-wpnl="' <<<"$AX" && grep -q 'href="/sample-page/"' <<<"$AX"; check "ajax exit: converted, normal link kept" $? "$AX"

# Core sitemaps: hidden URLs (the cart page) are left out, other pages stay.
SM="$(curl -sfL "$URL/wp-sitemap-posts-page-1.xml")"
grep -q '/sample-page/' <<<"$SM"; check "sitemap keeps normal page" $? ""
grep -q '/cart/' <<<"$SM"; [ $? -ne 0 ]; check "sitemap drops cart page" $? ""
curl -sfL "$URL/wp-sitemap.xml" | grep -q 'wp-sitemap-posts-page-1.xml'; check "sitemap index" $? ""

# Checks inside WordPress.
group() { # group name, address (default: admin area)
	JSON="$(curl -sf -m 170 "$URL${2:-/wp-admin/admin-post.php}?wpnl_it=$1")"
	if [ -z "$JSON" ]; then check "$1 checks answered" 1 ""; return; fi
	R="$(echo "$JSON" | node -e 'let s="";process.stdin.on("data",d=>s+=d).on("end",()=>{let f=0;for(const [n,ok,d] of JSON.parse(s)){console.log((ok?"ok   ":"FAIL ")+n+(ok||!d?"":" ("+d+")"));if(!ok)f=1}process.exit(f)})')"
	RC=$?
	echo "$R"
	[ $RC -eq 0 ] || FAIL=1
}
robots() { curl -sfIL "$URL$1" | grep -qi '^x-robots-tag: noindex'; }

# A new site opens with the setup (before anything else changes the settings).
group setup

# "Hide all other parameters too": any parameter that is not allowed gets noindex, over HTTP.
robots "/sample-page/?brandx=1"; [ $? -ne 0 ]; check "other parameters: off, unknown parameter untouched" $? ""
group params_on
robots "/sample-page/?brandx=1"; check "other parameters: unknown parameter noindex" $? ""
robots "/sample-page/?lang=en"; [ $? -ne 0 ]; check "other parameters: allowed parameter untouched" $? ""
robots "/sample-page/?lang=en&brandx=1"; check "other parameters: mixed parameters noindex" $? ""
robots "/sample-page/"; [ $? -ne 0 ]; check "other parameters: normal page untouched" $? ""
group params_off

# Pages 2 and later of the chosen sections (authors, shop): noindex, links stay.
group paged_on
P2="$(curl -sfL "$URL/author/admin/page/2/")"
grep -qi '<meta name=.robots. content=.[^>]*noindex' <<<"$P2"; check "paged: meta robots on page 2 of an author" $? ""
robots "/author/admin/page/2/"; check "paged: X-Robots-Tag on page 2 of an author" $? ""
robots "/shop/page/2/"; check "paged: page 2 of the shop" $? ""
robots "/author/admin/"; [ $? -ne 0 ]; check "paged: page 1 untouched" $? ""
code() { curl -s -o /dev/null -w '%{http_code}' "$1"; }
[ "$(code "$URL/page/2/")" = 200 ] && ! robots "/page/2/"; check "paged: blog not chosen, untouched" $? ""
curl -sfL "$URL/author/admin/" | grep -q 'href="[^"]*/author/admin/page/2/'; check "paged: link to page 2 stays" $? ""
group paged_off
robots "/author/admin/page/2/"; [ $? -ne 0 ]; check "paged: off again" $? ""

# Clean-up of old URLs: temporary sitemap, without a rewrite rule, and Googlebot's visits.
MAP="$URL/noinlink-old-urls-0123456789abcdef.xml"
BOT="Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)"
code() { curl -s -o /dev/null -w '%{http_code}' "$1"; }
[ "$(code "$MAP")" = 404 ]; check "cleanup: no sitemap before the start" $? ""
group cleanup_on
SM="$(curl -s "$MAP")"
[ "$(grep -c '<loc>' <<<"$SM")" = 2 ] && grep -q 'filter_color=red,blue' <<<"$SM"; check "cleanup: sitemap lists the hidden URLs" $? "$SM"
curl -sI "$MAP" | grep -qi '^content-type: application/xml'; check "cleanup: sitemap content type" $? ""
[ "$(code "$URL/noinlink-old-urls-0123456789abcdee.xml")" = 404 ]; check "cleanup: wrong address is not found" $? ""
curl -s -A "$BOT" -o /dev/null "$MAP"
curl -sL -A "$BOT" -o /dev/null "$URL/shop/?orderby=date"
[ "$(curl -s "$MAP" | grep -c '<loc>')" = 1 ]; check "cleanup: visited URL leaves the sitemap" $? ""
# Behind a CDN: the visitor's address comes in a header, believed only from the addresses in the settings.
group ip_on
curl -s -A "$BOT" -H "X-Real-IP: 66.249.66.1" -o /dev/null "$MAP"
curl -s -A "$BOT" -o /dev/null "$MAP"
curl -s -A "$BOT" -H "X-Real-IP: 66.249.66.1" -o /dev/null "$URL/noinlink-old-urls-0123456789abcdee.xml"
group ip_off
group cleanup_pause
[ "$(code "$MAP")" = 410 ]; check "cleanup: no sitemap while noindex is off" $? "$(code "$MAP")"
group cleanup_off

group admin
group checkup
group editions
group cron /
group bgscan

[ $FAIL -eq 0 ] || { echo "--- Playground log (tail) ---"; tail -40 "$LOG"; }
[ $FAIL -eq 0 ] && echo "All integration checks passed." || echo "Integration checks failed."
exit $FAIL
