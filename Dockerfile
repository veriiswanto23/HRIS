# Stage 1: Build Frontend Assets (React + TypeScript + Vite + Tailwind v4)
FROM node:22-alpine AS frontend-builder
WORKDIR /app
COPY package.json package-lock.json* ./
RUN npm ci --no-audit --no-fund
COPY resources ./resources
COPY public ./public
COPY vite.config.js tsconfig.json ./
RUN npm run build

# Stage 2: Nginx with static public files & compiled Vite assets (safe for fresh git clone)
FROM nginx:1.27-alpine AS nginx
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY public /var/www/html/public
COPY --from=frontend-builder /app/public/build /var/www/html/public/build

# Stage 3: PHP 8.3 FPM + Laravel Extensions
FROM php:8.3-fpm-alpine AS app
WORKDIR /var/www/html

RUN apk add --no-cache \
    bash \
    curl \
    git \
    unzip \
    libpq-dev \
    libpng-dev \
    libjpeg-turbo-dev \
    libwebp-dev \
    freetype-dev \
    libzip-dev \
    icu-dev \
    oniguruma-dev \
    postgresql-client \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) \
        pdo_pgsql \
        pgsql \
        gd \
        zip \
        intl \
        bcmath \
        mbstring \
        opcache \
        pcntl

# Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Copy project source
COPY . .
COPY --from=frontend-builder /app/public/build ./public/build

# Prepare writable Laravel directories before composer/artisan scripts
RUN mkdir -p \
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
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache \
    && chmod 775 storage storage/framework storage/framework/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

# Install PHP dependencies (production-safe + autoloader)
RUN composer install --no-interaction --prefer-dist --optimize-autoloader

# Permissions & entrypoint
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache \
    && chmod 775 storage storage/framework storage/framework/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

# PHP production-friendly upload & timezone config
RUN { \
        echo "upload_max_filesize=8M"; \
        echo "post_max_size=12M"; \
        echo "memory_limit=256M"; \
        echo "date.timezone=Asia/Jakarta"; \
    } > /usr/local/etc/php/conf.d/hris.ini

EXPOSE 9000
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm"]
