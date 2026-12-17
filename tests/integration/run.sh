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

"$CLI" server --port="$PORT" --blueprint="$(pwd)/blueprint.json" \
	--mount="$ROOT:/wordpress/wp-content/plugins/wpnoinlink" \
	--mount="$(pwd)/mu-plugins:/wordpress/wp-content/mu-plugins" >"$LOG" 2>&1 &
PID=$!
trap 'kill $PID 2>/dev/null' EXIT

# The server answers before the blueprint has finished; "Ready!" comes after the last step.
for _ in $(seq 1 300); do
	grep -q "Ready!" "$LOG" && break
	if ! kill -0 $PID 2>/dev/null; then echo "Playground stopped (a blueprint step failed):"; cat "$LOG"; exit 1; fi
	sleep 2
done
grep -q "Ready!" "$LOG" || { echo "Playground did not start:"; cat "$LOG"; exit 1; }

check() { # name, condition result (0 = pass), detail
	if [ "$2" -eq 0 ]; then echo "ok   $1"; else echo "FAIL $1 $3"; FAIL=1; fi
}

# The WP-CLI commands (status, test, bgscan) run as blueprint steps: a failing step stops
# Playground before the server starts, so reaching this line means they passed.
echo "ok   wp wpnl status, test and bgscan"

# Front end: sorting and cart links are hidden, normal links stay, hidden URLs get noindex.
PAGE="$(curl -sfL "$URL/links/")"
grep -q 'href="[^"]*orderby=price' <<<"$PAGE"; [ $? -ne 0 ]; check "sorting link hidden" $? ""
grep -q 'href="[^"]*add-to-cart' <<<"$PAGE"; [ $? -ne 0 ]; check "cart link hidden" $? ""
grep -q 'data-wpnl="' <<<"$PAGE"; check "hidden links keep data-wpnl" $? ""
grep -q 'href="[^"]*/sample-page/' <<<"$PAGE"; check "normal link untouched" $? ""
SHOP="$(curl -sfL "$URL/shop/?orderby=price")"
grep -qi '<meta name=.robots. content=.[^>]*noindex' <<<"$SHOP"; check "noindex on hidden URL" $? ""
curl -sfI "$URL/shop/?orderby=price" | grep -qi '^x-robots-tag: noindex'; check "X-Robots-Tag on hidden URL" $? ""
curl -sfL "$URL/sample-page/" | grep -qi '<meta name=.robots. content=.[^>]*noindex'; [ $? -ne 0 ]; check "no noindex on normal page" $? ""

# Checks inside WordPress.
for GROUP in admin bgscan; do
	JSON="$(curl -sf -m 170 "$URL/wp-admin/admin-post.php?wpnl_it=$GROUP")"
	if [ -z "$JSON" ]; then check "$GROUP checks answered" 1 ""; continue; fi
	R="$(echo "$JSON" | node -e 'let s="";process.stdin.on("data",d=>s+=d).on("end",()=>{let f=0;for(const [n,ok,d] of JSON.parse(s)){console.log((ok?"ok   ":"FAIL ")+n+(ok||!d?"":" ("+d+")"));if(!ok)f=1}process.exit(f)})')"
	RC=$?
	echo "$R"
	[ $RC -eq 0 ] || FAIL=1
done

[ $FAIL -eq 0 ] && echo "All integration checks passed." || echo "Integration checks failed."
exit $FAIL
