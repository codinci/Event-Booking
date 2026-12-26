#!/usr/bin/env bash
# Checks a running demo from the outside: scripts/demo-smoke.sh https://localhost:8443
# Set INSECURE=1 for a self-made certificate.
set -euo pipefail

url="${1:?Usage: scripts/demo-smoke.sh <url>}"
url="${url%/}"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
options=(-sS --max-time 20 -b "$tmp/cookies" -c "$tmp/cookies")
[ "${INSECURE:-}" = 1 ] && options+=(-k)
failed=0

check() { # name, expected, actual
    if [ "$2" = "$3" ]; then echo "ok    $1"; else echo "FAIL  $1: expected '$2', got '$3'"; failed=1; fi
}
status() { curl "${options[@]}" -o "$tmp/body" -D "$tmp/headers" -w '%{http_code}' "$@"; }
header() { grep -i "^$1:" "$tmp/headers" | tail -1 | cut -d' ' -f2- | tr -d '\r'; }
post() {
    local token
    token="$(awk '$6 == "XSRF-TOKEN" { print $7 }' "$tmp/cookies" | sed 's/%3D/=/g; s/%2B/+/g; s/%2F/\//g')"
    status -X POST -H "X-XSRF-TOKEN: $token" "$url$1"
}

check 'is ready' 200 "$(status "$url/ready")"
check 'home page' 200 "$(status "$url/")"
check 'stays out of search engines' 'noindex, nofollow' "$(header X-Robots-Tag)"
check 'demo page' 200 "$(status "$url/demo")"
check 'needs a CSRF token' 419 "$(status -X POST "$url/demo/admin")"
check 'has no sign-in form' 302 "$(status "$url/login")"
check 'settings file is not public' 404 "$(status "$url/.env")"
check 'database is not public' 404 "$(status "$url/../storage/demo/template.sqlite" --path-as-is)"

for journey in attendee:/bookings organizer:/organizer/wallet admin:/admin/refunds; do
    role="${journey%%:*}"
    check "sign in as $role" 302 "$(post "/demo/$role")"
    case "$url" in https:*) check "  over a secure cookie" 1 "$(grep -i '^set-cookie: gather_demo=\|^set-cookie: .*session=' "$tmp/headers" | grep -ci 'secure' | sed 's/^[1-9][0-9]*$/1/')" ;; esac
    check "  opens ${journey#*:}" 200 "$(status "$url${journey#*:}")"
done

check 'account changes are blocked' 302 "$(post /passkeys/confirm)"
check 'starting over' 302 "$(post /demo/reset)"

exit "$failed"
