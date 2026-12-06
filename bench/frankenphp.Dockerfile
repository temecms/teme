# Benchmark only (branch bench/php-runtime, never merged): Teme's built app,
# served by FrankenPHP instead of nginx + PHP-FPM. The app tree comes from
# the image the main Dockerfile builds, so the code, vendor and assets match.
ARG APP_IMAGE=teme:fpm
FROM ${APP_IMAGE} AS app

FROM serversideup/php:8.4-frankenphp-trixie-v5.2.4
USER root
RUN install-php-extensions intl exif gd apcu
ENV APP_NAME=Teme \
    APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    LOG_LEVEL=warning \
    APP_MAINTENANCE_DRIVER=cache \
    APP_MAINTENANCE_STORE=database \
    CACHE_STORE=database \
    QUEUE_CONNECTION=database \
    SESSION_DRIVER=database \
    DB_CONNECTION=pgsql \
    APP_CONFIG_CACHE=/var/www/html/storage/framework/cache/config.php \
    APP_ROUTES_CACHE=/var/www/html/storage/framework/cache/routes-v7.php \
    AUTORUN_ENABLED=false \
    AUTORUN_LARAVEL_MIGRATION=false \
    SHOW_WELCOME_MESSAGE=false \
    PHP_OPCACHE_ENABLE=1 \
    PHP_OPCACHE_VALIDATE_TIMESTAMPS=0 \
    PHP_UPLOAD_MAX_FILE_SIZE=100M \
    PHP_POST_MAX_SIZE=100M \
    APP_BASE_PATH=/var/www/html \
    COMPOSER_ALLOW_SUPERUSER=1
COPY --from=app --chown=www-data:www-data /var/www/html /var/www/html
COPY bench/Caddyfile.classic /etc/bench/Caddyfile.classic
COPY bench/Caddyfile.worker /etc/bench/Caddyfile.worker
COPY docker/caddy/teme-static.caddy /etc/bench/teme-static.caddy
COPY --chmod=755 bench/franken-start.sh /usr/local/bin/franken-start
ARG OCTANE=0
RUN if [ "$OCTANE" = 1 ]; then \
        cd /var/www/html \
        && composer require "laravel/octane:^2.26" --no-interaction --no-progress --no-scripts --update-no-dev --optimize-autoloader --ignore-platform-req=ext-sockets --ignore-platform-req=ext-bcmath \
        && php artisan package:discover --no-interaction \
        && printf '%s\n' '<?php' "require __DIR__.'/../vendor/laravel/octane/bin/frankenphp-worker.php';" > public/frankenphp-worker.php \
        && chown -R www-data:www-data /var/www/html; \
    fi
USER www-data
CMD ["franken-start"]
