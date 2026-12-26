#!/usr/bin/env bash
# Restores a backup into a NEW database, so it can never overwrite the live one.
#   scripts/restore.sh <container> <file> <new-database>
# Check the result, then point DB_DATABASE at it. The old database is still there
# if you need to go back.
set -euo pipefail

container="${1:?Usage: scripts/restore.sh <container> <file> <new-database>}"
file="${2:?Usage: scripts/restore.sh <container> <file> <new-database>}"
database="${3:?Usage: scripts/restore.sh <container> <file> <new-database>}"

if ! [[ "$database" =~ ^[A-Za-z0-9_]{1,64}$ ]]; then
    echo 'Use only letters, numbers and _ in the database name.' >&2
    exit 1
fi

if ! (cd "$(dirname "$file")" && sha256sum --check --status "$(basename "$file").sha256"); then
    echo 'The backup does not match its checksum. Nothing was restored.' >&2
    exit 1
fi

sql() { docker exec -i "$container" sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -uroot --batch --skip-column-names "$@"' mysql "$@"; }

if [ -n "$(sql -e "select schema_name from information_schema.schemata where schema_name = '$database'" </dev/null)" ]; then
    echo "$database already exists. Choose a new name." >&2
    exit 1
fi

sql -e "create database \`$database\` character set utf8mb4 collate utf8mb4_unicode_ci" </dev/null
gzip -dc "$file" | sql "$database"

echo "Restored $(sql -e "select count(*) from information_schema.tables where table_schema = '$database'" </dev/null) tables into $database."
