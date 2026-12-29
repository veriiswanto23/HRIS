#!/usr/bin/env bash
set -euo pipefail

# Script backup PostgreSQL HRIS Internal (kompresi custom format pg_dump -Fc)
# Pemakaian:
#   ./docker/backup.sh
#   RETENTION_DAYS=14 BACKUP_DIR=./backups ./docker/backup.sh

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-5432}"
DB_DATABASE="${DB_DATABASE:-hris_internal}"
DB_USERNAME="${DB_USERNAME:-hris_user}"
BACKUP_DIR="${BACKUP_DIR:-$(dirname "$0")/backups}"
RETENTION_DAYS="${RETENTION_DAYS:-30}"
USE_DOCKER="${USE_DOCKER:-auto}"

mkdir -p "$BACKUP_DIR"

TIMESTAMP="$(date +%Y%m%d_%H%M%S)"
OUT_FILE="${BACKUP_DIR}/hris_${DB_DATABASE}_${TIMESTAMP}.dump"

echo "[backup] Memulai backup database '${DB_DATABASE}' -> ${OUT_FILE}"

if [ "$USE_DOCKER" = "true" ] || { [ "$USE_DOCKER" = "auto" ] && command -v docker >/dev/null 2>&1 && docker ps --format '{{.Names}}' | grep -qx 'hris_db'; }; then
    docker exec -e PGPASSWORD="${DB_PASSWORD:-hris_local_password}" hris_db \
        pg_dump -U "$DB_USERNAME" -d "$DB_DATABASE" -Fc --no-owner --no-acl > "$OUT_FILE"
else
    PGPASSWORD="${DB_PASSWORD:-hris_local_password}" \
        pg_dump -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USERNAME" -d "$DB_DATABASE" -Fc --no-owner --no-acl -f "$OUT_FILE"
fi

if [ ! -s "$OUT_FILE" ]; then
    echo "[backup] GAGAL: file backup kosong!" >&2
    rm -f "$OUT_FILE"
    exit 1
fi

SIZE="$(du -h "$OUT_FILE" | cut -f1)"
echo "[backup] BERHASIL: ${OUT_FILE} (${SIZE})"

# Hapus backup lama melebihi RETENTION_DAYS
find "$BACKUP_DIR" -type f -name "hris_${DB_DATABASE}_*.dump" -mtime "+${RETENTION_DAYS}" -delete
echo "[backup] Retensi diterapkan (${RETENTION_DAYS} hari)."
