# syntax=docker/dockerfile:1

# ---- base: PHP-FPM + nginx with the extensions the app needs ----
FROM serversideup/php:8.4-fpm-nginx AS base
USER root
RUN install-php-extensions intl gd exif bcmath
ENV PHP_OPCACHE_ENABLE=1 \
    PHP_UPLOAD_MAX_FILE_SIZE=50M \
    PHP_POST_MAX_SIZE=55M \
    NGINX_WEBROOT=/var/www/html/public
WORKDIR /var/www/html

# ---- dev: source is bind-mounted, composer available ----
FROM base AS dev
ENV PHP_OPCACHE_ENABLE=0
USER www-data

# ---- test: code + dev dependencies, used by CI (`php artisan test`) ----
FROM base AS test
COPY --chown=www-data:www-data . .
USER www-data
ENV APP_ENV=testing
RUN composer install --no-interaction --prefer-dist --no-progress \
 && cp .env.example .env \
 && php artisan key:generate
CMD ["php", "artisan", "test"]

# ---- vendor: install production dependencies ----
FROM base AS vendor
COPY --chown=www-data:www-data composer.json composer.lock ./
USER www-data
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist

# ---- prod: immutable image for Portainer ----
FROM base AS prod
COPY --chown=www-data:www-data --from=vendor /var/www/html/vendor ./vendor
COPY --chown=www-data:www-data . .
USER www-data
RUN composer dump-autoload --optimize --no-dev \
 && php artisan filament:assets \
 && php artisan package:discover --ansi
