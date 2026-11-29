#!/usr/bin/env bash
set -euo pipefail

BRANCH="${1:-main}"

cd /var/www/yerh
PREV_HEAD=$(git rev-parse HEAD)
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

if [ -d /var/www/moodle/public ] && { [ "${2:-}" = "--sync-moodle" ] || git -C /var/www/yerh diff --name-only "$PREV_HEAD" HEAD -- deploy/moodle/ | grep -q .; }; then
  mkdir -p /var/www/moodle/public/local/yerhsso/pix
  cp -a /var/www/yerh/deploy/moodle/local/yerhsso/. /var/www/moodle/public/local/yerhsso/
  cp -f /var/www/yerh/deploy/moodle/templates/loginform.mustache /var/www/moodle/public/lib/templates/loginform.mustache
  mkdir -p /var/www/moodle/public/theme/boost/templates/core
  cp -a /var/www/yerh/deploy/moodle/theme/boost/templates/core/. /var/www/moodle/public/theme/boost/templates/core/
  chown -R www-data:www-data /var/www/moodle/public/local/yerhsso /var/www/moodle/public/lib/templates/loginform.mustache /var/www/moodle/public/theme/boost/templates/core
  sudo -u www-data php /var/www/yerh/deploy/moodle/apply-yerh-moodle-theme.php /var/www/moodle
  sudo -u www-data php /var/www/moodle/admin/cli/purge_caches.php
  echo "MOODLE_SYNC_COMPLETE"
fi

echo "DEPLOY_COMPLETE branch=$BRANCH"
