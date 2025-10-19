#!/bin/sh
set -e

if [ ! -f /var/www/html/artisan ]; then
    mkdir -p /var/www/html
    cp -a /opt/app/. /var/www/html/
fi

cd /var/www/html

if [ ! -d storage/logs ]; then
    mkdir -p storage/logs
fi

chown -R www-data:www-data storage bootstrap/cache

if [ ! -L public/storage ]; then
    php artisan storage:link >/dev/null 2>&1 || true
fi

if [ $# -gt 0 ]; then
    exec "$@"
fi

exec php-fpm
