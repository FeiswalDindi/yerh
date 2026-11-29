#!/usr/bin/env bash
set -euo pipefail

BRANCH="${1:-main}"

cd /var/www/yerh
git fetch origin
git checkout "$BRANCH"
git pull --ff-only origin "$BRANCH"

cd /var/www/yerh/backend
composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache

chown -R www-data:www-data storage bootstrap/cache
supervisorctl restart yerh-queue-worker:* || true

echo "DEPLOY_COMPLETE branch=$BRANCH"
