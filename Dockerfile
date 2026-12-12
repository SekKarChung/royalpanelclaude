FROM node:22-bookworm-slim AS frontend
RUN apt-get update && apt-get install -y --no-install-recommends php-cli && rm -rf /var/lib/apt/lists/*
WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci
COPY build_builder_assets.cjs copy_theme_assets.php ./
COPY tools/vendor-admin-assets.cjs tools/vendor-admin-assets.cjs
COPY assets/ assets/
COPY public/ public/
COPY core/temp/client/ core/temp/client/
RUN node build_builder_assets.cjs && node tools/vendor-admin-assets.cjs && php copy_theme_assets.php

FROM composer:2 AS composer_binary

FROM php:8.3-fpm-bookworm AS app
RUN apt-get update && apt-get install -y --no-install-recommends libcurl4-openssl-dev libonig-dev libzip-dev libsodium-dev python3 python-is-python3 default-mysql-client \
    && docker-php-ext-install -j$(nproc) bcmath curl mbstring pdo_mysql sodium zip \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer_binary /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --optimize-autoloader \
    && rm /usr/local/bin/composer
COPY index.php ./
COPY int/ int/
COPY core/ core/
COPY db/schema.sql db/schema.sql
COPY tools/project_paths.php tools/migration_inventory.php tools/migration_inventory_lib.php tools/schema_check.php tools/backfill_active_order_links.php tools/builder_history_audit.php tools/install.php tools/backup.php tools/cron_health.php tools/child_panels.php tools/
COPY --from=frontend /build/assets/ assets/
COPY --from=frontend /build/public/ public/
COPY docker/health.php docker/preflight.php docker/tls_check.php docker/
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-royalpanel.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/royalpanel.ini
RUN mkdir -p logs uploads private images img/files assets/uploads/music core/temp/cache /var/lib/royalpanel/cron \
    && chown -R www-data:www-data logs uploads private images img/files assets/uploads/music core/temp/cache /var/lib/royalpanel/cron
EXPOSE 9000
CMD ["sh", "-c", "php docker/preflight.php && php core/module/admin/migrations/run_migration_cli.php --check && php tools/schema_check.php && exec php-fpm"]

FROM nginx:1.30.6-alpine AS web
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=frontend /build/public/ /app/public/
RUN mkdir -p /app/images /app/img/files /app/uploads
EXPOSE 8080
