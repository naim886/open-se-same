#!/bin/sh

cd /var/www

# php artisan migrate:fresh --seed
php artisan migrate
php artisan assets:minify
php artisan sitemap:generate
php artisan o:c
php artisan config:cache

# PHP-FPM and the queue worker run as www-data, while artisan above ran as root.
# Hand every writable path back to www-data so root-created daily log files can
# never make web requests fail with "Permission denied" when logging.
mkdir -p storage/logs storage/framework/cache storage/framework/sessions storage/framework/views storage/app/public bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache

/usr/bin/supervisord -c /etc/supervisord.conf
