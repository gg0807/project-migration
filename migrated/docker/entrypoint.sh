#!/bin/sh
set -eu

cd /var/www/html

# Ensure Composer packages (CakePHP 2 PHP 8 fork) and the PSR-4 autoloader exist
if [ ! -f vendor/cakephp/cakephp/lib/Cake/bootstrap.php ] || [ ! -f vendor/autoload.php ]; then
    echo "[entrypoint] Installing Composer dependencies (CakePHP 2 PHP 8 fork)..."
    composer install --no-interaction --no-progress --prefer-dist
fi

# Ensure CakePHP tmp/cache and tmp/logs directories are writable by www-data
mkdir -p app/tmp/cache/models app/tmp/cache/persistent app/tmp/cache/views app/tmp/logs
chown -R www-data:www-data app/tmp
chmod -R 0775 app/tmp

exec docker-php-entrypoint "$@"
