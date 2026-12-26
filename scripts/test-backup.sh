#!/usr/bin/env bash
# Proves that a backup can really be restored, in a MySQL of its own that is deleted
# afterwards. Needs Docker, PHP and vendor/.
set -euo pipefail
cd "$(dirname "$0")/.."

container="gather-backup-test-$$"
folder="$(mktemp -d)"
trap 'docker rm -fv "$container" >/dev/null 2>&1 || true; rm -rf "$folder"' EXIT

docker run -d --name "$container" -e MYSQL_ROOT_PASSWORD=backup-test-only -e MYSQL_DATABASE=gather \
    -p 127.0.0.1::3306 mysql:8.4 >/dev/null
query() { docker exec "$container" mysql -h127.0.0.1 -uroot -pbackup-test-only -BN -e "$1" 2>/dev/null; }

for _ in $(seq 90); do query 'select 1' >/dev/null && break; sleep 1; done
query 'select 1' >/dev/null

port="$(docker port "$container" 3306/tcp | head -1 | sed 's/.*://')"
export APP_ENV=testing DB_CONNECTION=mysql DB_URL= DB_HOST=127.0.0.1 DB_PORT="$port" DB_DATABASE=gather \
    DB_USERNAME=root DB_PASSWORD=backup-test-only CACHE_STORE=array QUEUE_CONNECTION=sync MAIL_MAILER=array
php artisan migrate --force >/dev/null
php artisan db:seed --class=DemoSeeder --force >/dev/null

contents() {
    local table
    for table in $(query "select table_name from information_schema.tables where table_schema = '$1' order by 1"); do
        query "checksum table \`$1\`.\`$table\`" | sed "s/^$1\.//"
    done
}
fails() { if "$@" >/dev/null 2>&1; then echo "FAIL  should have been refused: $*"; exit 1; fi; }

before="$(contents gather)"
[ "$(query 'select count(*) from gather.events')" -gt 0 ]
file="$(bash scripts/backup.sh "$container" "$folder")"
query 'delete from gather.booking_items; delete from gather.bookings; update gather.events set title = "Lost"'

bash scripts/restore.sh "$container" "$file" gather_restored
if [ "$(contents gather_restored)" != "$before" ]; then echo 'FAIL  the restored data is different'; exit 1; fi
echo 'ok    every table is identical after a restore'

fails bash scripts/restore.sh "$container" "$file" gather
fails bash scripts/restore.sh "$container" "$file" 'gather; drop database gather'
echo 'ok    an existing database is never overwritten'

printf 'x' >> "$file"
fails bash scripts/restore.sh "$container" "$file" gather_damaged
echo 'ok    a damaged backup is refused'

fails bash scripts/backup.sh gather-no-such-container "$folder"
[ "$(find "$folder" -name '*.sql.gz' | wc -l)" -eq 1 ]
echo 'ok    a failed backup leaves no file behind'
