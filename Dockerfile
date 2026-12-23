# syntax=docker/dockerfile:1

FROM composer:2 AS composer_deps
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-scripts \
    --prefer-dist \
    --optimize-autoloader \
    --ignore-platform-reqs

FROM node:22-alpine AS frontend_build
WORKDIR /app
COPY package.json package-lock.json vite.config.js ./
RUN npm ci
COPY resources ./resources
COPY app/Filament ./app/Filament
COPY --from=composer_deps /app/vendor ./vendor
RUN npm run build

FROM php:8.4-fpm-alpine AS runtime
WORKDIR /var/www/html

RUN apk add --no-cache \
    nginx \
    tzdata \
    netcat-openbsd

COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions \
    bcmath \
    exif \
    gd \
    intl \
    mbstring \
    opcache \
    pcntl \
    pdo_pgsql \
    pdo_sqlite \
    zip \
    && rm -f /usr/local/bin/install-php-extensions

COPY . /var/www/html
COPY --from=composer_deps /app/vendor /var/www/html/vendor
COPY --from=frontend_build /app/public/build /var/www/html/public/build

COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-hrppn.ini
COPY docker/php/zz-hrppn-fpm.conf /usr/local/etc/php-fpm.d/zz-hrppn.conf
COPY docker/nginx/default.conf /etc/nginx/http.d/default.conf
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh

RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh \
    && chmod +x /usr/local/bin/entrypoint.sh \
    && rm -f bootstrap/cache/*.php \
    && mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && php artisan package:discover --ansi \
    && php artisan filament:assets \
    && php artisan filament:cache-components \
    && php artisan icons:cache \
    && php artisan route:cache \
    && php artisan event:cache \
    && chown -R www-data:www-data storage bootstrap/cache public

ENV TZ=Asia/Kuala_Lumpur

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=30s --retries=3 \
    CMD wget -qO- "http://127.0.0.1:${PORT:-8080}/up" >/dev/null || exit 1

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
