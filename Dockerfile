# syntax=docker/dockerfile:1

# ---------------------------------------------------------------------------
# Stage 1 — frontend assets (Vite build)
# ---------------------------------------------------------------------------
FROM node:22-alpine AS frontend

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY resources/ resources/
COPY vite.config.js ./

RUN npm run build

# ---------------------------------------------------------------------------
# Stage 2 — PHP dependencies (Composer, no dev packages)
# ---------------------------------------------------------------------------
FROM composer:2 AS vendor

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-scripts \
    --no-plugins \
    --ignore-platform-reqs \
    --prefer-dist \
    --optimize-autoloader

# ---------------------------------------------------------------------------
# Stage 3 — runtime image (php-fpm; nginx runs as the separate `web` stage)
# ---------------------------------------------------------------------------
FROM php:8.3-fpm-alpine AS app

RUN apk add --no-cache \
        libzip \
        icu-libs \
        libpq \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        libzip-dev \
        icu-dev \
        postgresql-dev \
        linux-headers \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql \
        pdo_mysql \
        bcmath \
        intl \
        zip \
        opcache \
        pcntl \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-app.conf

WORKDIR /var/www/html

# Application source (see .dockerignore for what is excluded — notably
# vendor/, node_modules/ and .env, which are supplied by the stages below
# and by the runtime environment respectively).
COPY . .

# Dependencies and built assets from the earlier stages.
COPY --from=vendor /app/vendor ./vendor
COPY --from=frontend /app/public/build ./public/build

# config/route/view/event caches are built at container start by the
# entrypoint, because they depend on the runtime environment.
RUN php artisan config:clear \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache

COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

# php-fpm pool sizing (docker/php-fpm.conf); override per deployment.
ENV PHP_FPM_MAX_CHILDREN=32 \
    PHP_FPM_START_SERVERS=4 \
    PHP_FPM_MIN_SPARE=2 \
    PHP_FPM_MAX_SPARE=8

USER www-data

EXPOSE 9000

ENTRYPOINT ["entrypoint.sh"]
CMD ["php-fpm"]

# ---------------------------------------------------------------------------
# Stage 4 — nginx serving public/ and proxying PHP to the `app` service
# ---------------------------------------------------------------------------
FROM nginx:1.27-alpine AS web

COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY public/ /var/www/html/public/
COPY --from=frontend /app/public/build /var/www/html/public/build

EXPOSE 8080
