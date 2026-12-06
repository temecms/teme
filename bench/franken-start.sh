#!/bin/sh
# Benchmark only: Teme's start step (config and route caches, the gates file),
# then FrankenPHP in the mode FRANKEN_MODE names (classic or worker).
set -eu
cd /var/www/html
php artisan config:cache --no-interaction
php artisan route:cache --no-interaction
php artisan teme:gates:compile --no-interaction || true
exec frankenphp run --config "/etc/bench/Caddyfile.${FRANKEN_MODE:-classic}"
