#!/usr/bin/env bash
set -euo pipefail

# Script uji & pemulihan (restore) backup PostgreSQL HRIS Internal.
# Pemakaian:
#   ./docker/restore.sh <path_file_dump> [target_db]
# Contoh uji restore aman (tidak menimpa DB utama):
#   ./docker/restore.sh ./docker/backups/hris_hris_internal_20261229.dump hris_restore_test

if [ $# -lt 1 ]; then
    echo "Pemakaian: $0 <path_file_dump> [target_db]" >&2
    exit 1
fi

DUMP_FILE="$1"
TARGET_DB="${2:-hris_restore_test}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-5432}"
DB_USERNAME="${DB_USERNAME:-hris_user}"
USE_DOCKER="${USE_DOCKER:-auto}"

if [ ! -f "$DUMP_FILE" ]; then
    echo "[restore] GAGAL: file dump '${DUMP_FILE}' tidak ditemukan." >&2
    exit 1
fi

if [ "$TARGET_DB" = "hris_internal" ] && [ "${ALLOW_OVERWRITE_PROD:-false}" != "true" ]; then
    echo "[restore] DITOLAK: Untuk mencegah kehilangan data, set ALLOW_OVERWRITE_PROD=true jika memang ingin memulihkan ke database utama." >&2
    exit 1
fi

echo "[restore] Memulihkan '${DUMP_FILE}' ke database '${TARGET_DB}'..."

if [ "$USE_DOCKER" = "true" ] || { [ "$USE_DOCKER" = "auto" ] && command -v docker >/dev/null 2>&1 && docker ps --format '{{.Names}}' | grep -qx 'hris_db'; }; then
    docker exec -e PGPASSWORD="${DB_PASSWORD:-hris_local_password}" hris_db \
        psql -U "$DB_USERNAME" -d postgres -v ON_ERROR_STOP=1 \
        -c "DROP DATABASE IF EXISTS \"${TARGET_DB}\";" \
        -c "CREATE DATABASE \"${TARGET_DB}\" OWNER \"${DB_USERNAME}\";"

    docker exec -i -e PGPASSWORD="${DB_PASSWORD:-hris_local_password}" hris_db \
        pg_restore -U "$DB_USERNAME" -d "$TARGET_DB" --no-owner --no-acl < "$DUMP_FILE"
else
    PGPASSWORD="${DB_PASSWORD:-hris_local_password}" \
        psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USERNAME" -d postgres -v ON_ERROR_STOP=1 \
        -c "DROP DATABASE IF EXISTS \"${TARGET_DB}\";" \
        -c "CREATE DATABASE \"${TARGET_DB}\" OWNER \"${DB_USERNAME}\";"

    PGPASSWORD="${DB_PASSWORD:-hris_local_password}" \
        pg_restore -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USERNAME" -d "$TARGET_DB" --no-owner --no-acl "$DUMP_FILE"
fi

echo "[restore] BERHASIL memulihkan backup ke '${TARGET_DB}'."
