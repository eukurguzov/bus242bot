#!/bin/sh
set -e

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate --force

if [ -n "$RENDER_EXTERNAL_URL" ]; then
    php artisan telegram:set-webhook "$RENDER_EXTERNAL_URL" || true
fi

chown -R www-data:www-data storage bootstrap/cache

php-fpm -D

su -s /bin/sh www-data -c 'php artisan zet:import-gtfs' &

exec nginx -g 'daemon off;'
