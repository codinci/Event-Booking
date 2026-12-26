#!/usr/bin/env bash
# Backs up the MySQL database in a Docker container to a compressed, checksummed file.
#   scripts/backup.sh <container> <folder>
# The file holds personal data: keep it private and encrypt it before it leaves this
# machine. Tickets are encrypted with APP_KEY, so keep that key too, somewhere else.
set -euo pipefail
umask 077

container="${1:?Usage: scripts/backup.sh <container> <folder>}"
folder="${2:?Usage: scripts/backup.sh <container> <folder>}"

mkdir -p "$folder"
name="gather-$(date -u +%Y%m%dT%H%M%SZ).sql.gz"
partial="$folder/.$name.partial"
trap 'rm -f "$partial"' EXIT

# One consistent moment, without stopping sales. The password stays inside the container.
docker exec "$container" sh -c '
    MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysqldump -uroot --single-transaction --quick \
        --routines --triggers --no-tablespaces --set-gtid-purged=OFF --hex-blob "$MYSQL_DATABASE"
' | gzip > "$partial"

# mysqldump writes this line last, so without it the backup was cut short.
if ! gzip -dc "$partial" | tail -n 1 | grep -q '^-- Dump completed'; then
    echo 'The backup is incomplete, so it was not kept.' >&2
    exit 1
fi

mv "$partial" "$folder/$name"
(cd "$folder" && sha256sum "$name" > "$name.sha256")
echo "$folder/$name"
