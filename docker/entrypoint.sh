#!/usr/bin/env bash
set -e

cd /var/www/html

# Pastikan seluruh direktori cache & penyimpanan privat Laravel selalu ada dan writable
mkdir -p \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    storage/app/private/attendance-selfies \
    storage/app/private/attendance-corrections \
    storage/app/private/leave-attachments \
    storage/app/private/overtime-forms \
    storage/app/private/company-documents \
    storage/app/private/company-branding \
    bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true
chmod -R ug+rwX storage bootstrap/cache 2>/dev/null || true
chmod 775 storage storage/framework storage/framework/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache 2>/dev/null || true

if [ ! -f .env ] && [ -f .env.example ]; then
    cp .env.example .env
fi

# Bersihkan cache config/view lama agar VIEW_COMPILED_PATH & env terbaru selalu terbaca
php artisan config:clear --no-interaction >/dev/null 2>&1 || true
php artisan view:clear --no-interaction >/dev/null 2>&1 || true

if [ -z "${APP_KEY:-}" ] && ! grep -q '^APP_KEY=base64:' .env 2>/dev/null; then
    php artisan key:generate --force --no-interaction || true
fi

if [ "${SKIP_MIGRATE:-false}" != "true" ]; then
    echo "Menunggu PostgreSQL siap di ${DB_HOST:-db}:${DB_PORT:-5432}..."
    until pg_isready -h "${DB_HOST:-db}" -p "${DB_PORT:-5432}" -U "${DB_USERNAME:-hris_user}" >/dev/null 2>&1; do
        sleep 2
    done

    php artisan migrate --force --no-interaction

    if [ "${RUN_SEEDERS:-false}" = "true" ] && [ "${APP_ENV:-local}" != "production" ]; then
        php artisan db:seed --force --no-interaction || true
        php artisan db:seed --class=Stage2Seeder --force --no-interaction || true
        php artisan db:seed --class=Stage3Seeder --force --no-interaction || true
        php artisan db:seed --class=Stage4And5Seeder --force --no-interaction || true
    elif [ "${SEED_REGULATORY_PARAMS:-true}" = "true" ]; then
        # Hanya memuat parameter tarif/PTKP/TER/komponen resmi; data contoh dilewati otomatis di mode production.
        php artisan db:seed --class=Stage4And5Seeder --force --no-interaction || true
    fi
fi

chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true
chmod -R ug+rwX storage bootstrap/cache 2>/dev/null || true
chmod 775 storage storage/framework storage/framework/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache 2>/dev/null || true

exec "$@"
