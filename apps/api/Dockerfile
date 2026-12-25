# syntax=docker/dockerfile:1

# Production image for the WERP Laravel API on Render (Docker, free tier).
# PHP 8.4 is required because the current lockfile includes Symfony 8.2 (>= 8.4.1).
FROM php:8.4-fpm-alpine AS base

RUN apk add --no-cache \
        freetype-dev \
        icu-dev \
        libjpeg-turbo-dev \
        libpng-dev \
        libzip-dev \
        nginx \
        oniguruma-dev \
        postgresql-dev \
        supervisor \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        gd \
        intl \
        mbstring \
        opcache \
        pcntl \
        pdo_pgsql \
        pgsql \
        zip \
    && rm -rf /var/cache/apk/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Production dependencies installed in a separate stage.
FROM base AS vendor

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install \
        --no-dev \
        --no-interaction \
        --no-progress \
        --prefer-dist \
        --no-scripts \
        --no-autoloader

COPY . .
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative --no-scripts \
    && php artisan package:discover --ansi

# Final runtime image: PHP-FPM + Nginx + Supervisor.
FROM base AS runtime

WORKDIR /var/www/html

COPY --from=vendor /var/www/html ./
COPY docker/nginx.conf.template /etc/nginx/templates/werp.conf.template
COPY docker/supervisord.conf /etc/supervisor/conf.d/werp.conf
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-werp.conf
COPY docker/entrypoint.sh /usr/local/bin/werp-entrypoint
COPY docker/release.sh /usr/local/bin/werp-release

RUN chmod +x /usr/local/bin/werp-entrypoint /usr/local/bin/werp-release \
    && rm -f /etc/nginx/http.d/default.conf \
    && mkdir -p \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

# Render injects PORT at runtime; 10000 is the local default.
ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=json \
    LOG_LEVEL=info \
    PORT=10000 \
    RUN_MIGRATIONS=false \
    RUN_OPTIMIZE=false

EXPOSE 10000

HEALTHCHECK --interval=30s --timeout=5s --start-period=15s --retries=3 \
    CMD wget -q -O - "http://127.0.0.1:${PORT}/api/health" >/dev/null || exit 1

ENTRYPOINT ["werp-entrypoint"]
