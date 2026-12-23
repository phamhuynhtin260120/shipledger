# Một image, ba cách chạy:
#   web:     (mặc định) nginx + php-fpm, cổng 8080
#   worker:  php artisan queue:work --tries=3 --max-time=3600
#   lịch:    php artisan schedule:run

FROM serversideup/php:8.5-fpm-nginx AS base

FROM base AS vendor
WORKDIR /app
USER root
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-interaction

FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
RUN npm run build

FROM base
ENV PHP_OPCACHE_ENABLE=1 \
    AUTORUN_ENABLED=true \
    AUTORUN_LARAVEL_MIGRATION=false \
    AUTORUN_LARAVEL_STORAGE_LINK=false \
    LOG_CHANNEL=stderr \
    LOG_STDERR_FORMATTER="Monolog\\Formatter\\GoogleCloudLoggingFormatter"
COPY --chown=www-data:www-data --from=vendor /app /var/www/html
COPY --chown=www-data:www-data --from=assets /app/public/build /var/www/html/public/build
USER www-data
