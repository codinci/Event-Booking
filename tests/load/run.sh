#!/usr/bin/env bash
# Measures Gather under load on this machine, then deletes everything it started.
#   tests/load/run.sh             browsing and booking
#   USERS=200 tests/load/run.sh   with another number of users
# Results are written to test-results/load. See docs/performance.md.
set -euo pipefail
cd "$(dirname "$0")/../.."
export MSYS_NO_PATHCONV=1

compose() { docker compose -f tests/load/compose.yml "$@"; }
trap 'compose --profile run down --volumes --remove-orphans >/dev/null 2>&1' EXIT

# k6 runs as another user, so it has to be able to write here.
mkdir -p test-results/load && chmod 777 test-results/load
compose up --build --detach --wait app
failed=0
sql() { compose exec -T mysql mysql -uroot -pload-test-only -BN gather_load_test -e "$1" 2>/dev/null; }

echo '== Browsing'
compose run --rm ${USERS:+-e USERS="$USERS"} k6 run --quiet /scripts/browse.js || failed=1

echo '== Everyone books the same event at once'
compose run --rm ${USERS:+-e USERS="$USERS"} k6 run --quiet /scripts/book.js || failed=1

# What k6 saw is not enough: the database has to agree.
sold="$(sql 'select count(*) from bookings where event_id = 1')"
left="$(sql 'select available_quantity from ticket_types where id = 1')"
echo "== Database: $sold bookings for 100 tickets, $left left"
[ "$sold" = 100 ] && [ "$left" = 0 ] || failed=1

exit "$failed"
