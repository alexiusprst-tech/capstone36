#!/usr/bin/env bash
set -euo pipefail

PORT="${PORT:-8080}"
if [ "${PORT}" != "8080" ] && [ -w /etc/apache2/ports.conf ]; then
  sed -ri "s/Listen [0-9]+/Listen ${PORT}/g" /etc/apache2/ports.conf
  sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf
fi

# Ensure persistent Fly Volume directories exist
mkdir -p /var/www/html/storage/app/private \
  /var/www/html/storage/app/public \
  /var/www/html/storage/app/generated_docs \
  /var/www/html/storage/app/templates \
  /var/www/html/storage/app/temp \
  /var/www/html/storage/logs

# Seed master/blank templates into the mounted Fly Volume if missing
if [ -d /var/www/html/storage_templates_seed ] && [ ! -d /var/www/html/storage/app/templates/master ]; then
  cp -rn /var/www/html/storage_templates_seed/. /var/www/html/storage/app/templates/ || true
fi

rm -f /var/www/html/public/hot 2>/dev/null || true
rm -f /var/www/html/bootstrap/cache/*.php 2>/dev/null || true

php artisan package:discover --ansi
php artisan config:clear
php artisan route:clear
php artisan view:clear

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
  php artisan migrate --force --no-interaction
fi

php artisan config:cache
php artisan route:cache
php artisan view:cache

exec apache2-foreground
