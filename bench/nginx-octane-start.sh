#!/bin/sh
# Benchmark only: Teme's start step, the Octane worker in the background, nginx in front.
set -eu
cd /var/www/html
php artisan config:cache --no-interaction
php artisan route:cache --no-interaction
php artisan teme:gates:compile --no-interaction || true
frankenphp run --config /etc/bench/Caddyfile.backend &
exec nginx -c /etc/bench/nginx.conf -g 'daemon off;'
