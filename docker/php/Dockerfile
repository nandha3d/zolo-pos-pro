# syntax=docker/dockerfile:1.7

FROM node:24.23.0-bookworm-slim@sha256:f3690d9da7fcdea20facb2f14f08cbd0f6e442164d8b4bae44f11e850597b48f AS frontend
WORKDIR /build
COPY package.json package-lock.json vite.config.js tsconfig.json ./
COPY resources ./resources
COPY public ./public
RUN npm ci --no-fund && npm run build

FROM composer:2.10.3@sha256:2cf275428757e5435a667bfc0d038b14520ca02be2b1b70d44a05c8c19e2de48 AS composer

FROM php:8.5.13-fpm-bookworm@sha256:b339335d5afbf13a15433bfb93fc3030942c7f922b512fe4dd2341854c825daa AS base

RUN apt-get update && apt-get install -y --no-install-recommends \
    unzip libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
    libonig-dev libxml2-dev libsodium-dev libcurl4-openssl-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        pdo_mysql mbstring curl intl xml dom zip gd bcmath sockets sodium opcache \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-zolo.ini

FROM base AS vendor
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
RUN chown www-data:www-data /app
COPY --chown=www-data:www-data composer.json composer.lock ./
USER www-data
RUN composer validate --strict \
    && composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts \
    && composer check-platform-reqs --no-dev

FROM base AS app
WORKDIR /var/www/html

COPY --chown=www-data:www-data artisan composer.json composer.lock ./
COPY --chown=www-data:www-data app ./app
COPY --chown=www-data:www-data bootstrap ./bootstrap
COPY --chown=www-data:www-data config ./config
COPY --chown=www-data:www-data database ./database
COPY --chown=www-data:www-data lang ./lang
COPY --chown=www-data:www-data public ./public
COPY --chown=www-data:www-data resources ./resources
COPY --chown=www-data:www-data routes ./routes
COPY --from=vendor --chown=www-data:www-data /app/vendor /var/www/html/vendor
COPY --from=frontend --chown=www-data:www-data /build/public/build /var/www/html/public/build

RUN test -f /var/www/html/public/build/manifest.json \
    && test ! -f /var/www/html/.env \
    && test ! -d /var/www/html/main_script \
    && test ! -d /var/www/html/updated_file \
    && test ! -d /var/www/html/documentation \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs storage/app/private bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 0750 storage bootstrap/cache

USER www-data
HEALTHCHECK --interval=30s --timeout=5s --retries=3 CMD php-fpm -t || exit 1
CMD ["php-fpm"]

FROM base AS worker
WORKDIR /var/www/html
COPY --from=app --chown=www-data:www-data /var/www/html /var/www/html
USER www-data
HEALTHCHECK --interval=30s --timeout=5s --retries=3 CMD php artisan --version || exit 1
CMD ["php", "artisan", "queue:work", "--sleep=3", "--tries=3", "--max-time=3600"]
