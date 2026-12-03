#!/usr/bin/env bash
set -euo pipefail

BRANCH="${1:-main}"

cd /var/www/yerh
PREV_HEAD=$(git rev-parse HEAD)
git fetch origin
git checkout "$BRANCH"
DEPLOY_SHA="${YERH_DEPLOY_SHA:-origin/$BRANCH}"
git merge --ff-only "$DEPLOY_SHA"
if [ "$(git rev-parse HEAD)" != "$(git rev-parse "$DEPLOY_SHA")" ]; then
  echo "Refusing to deploy frontend assets for a different commit." >&2
  exit 1
fi

if [ -n "${YERH_UI_ARCHIVE:-}" ]; then
  ui_stage=$(mktemp -d)
  trap 'rm -rf -- "$ui_stage"; rm -f -- "$YERH_UI_ARCHIVE"' EXIT
  tar -xzf "$YERH_UI_ARCHIVE" -C "$ui_stage"
  test -s "$ui_stage/index.html"
fi

cd /var/www/yerh/backend
composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache

if [ -n "${YERH_UI_ARCHIVE:-}" ]; then
  mkdir -p public/ui
  mv "$ui_stage/index.html" "$ui_stage/index.html.next"
  cp -a "$ui_stage/." public/ui/
  mv -f public/ui/index.html.next public/ui/index.html
fi

chown -R www-data:www-data storage bootstrap/cache
systemctl reload php8.3-fpm || true
supervisorctl restart yerh-queue-worker:* || true

if [ -d /var/www/moodle/public ] && { [ "${2:-}" = "--sync-moodle" ] || git -C /var/www/yerh diff --name-only "$PREV_HEAD" HEAD -- deploy/moodle/ | grep -q .; }; then
  mkdir -p /var/www/moodle/public/local/yerhsso/pix
  cp -a /var/www/yerh/deploy/moodle/local/yerhsso/. /var/www/moodle/public/local/yerhsso/
  if [ -f /var/www/yerh/deploy/moodle/local/yerhsso/pix/favicon.ico ]; then
    cp -f /var/www/yerh/deploy/moodle/local/yerhsso/pix/favicon.ico /var/www/moodle/public/favicon.ico
    if [ -d /var/www/moodle/public/theme/boost/pix ]; then
      cp -f /var/www/yerh/deploy/moodle/local/yerhsso/pix/favicon.ico /var/www/moodle/public/theme/boost/pix/favicon.ico
    fi
  fi
  cp -f /var/www/yerh/deploy/moodle/templates/loginform.mustache /var/www/moodle/public/lib/templates/loginform.mustache
  mkdir -p /var/www/moodle/public/theme/boost/templates/core
  cp -a /var/www/yerh/deploy/moodle/theme/boost/templates/core/. /var/www/moodle/public/theme/boost/templates/core/
  chown -R www-data:www-data /var/www/moodle/public/local/yerhsso /var/www/moodle/public/lib/templates/loginform.mustache /var/www/moodle/public/theme/boost/templates/core /var/www/moodle/public/favicon.ico
  sudo -u www-data php /var/www/yerh/deploy/moodle/apply-yerh-moodle-theme.php /var/www/moodle
  sudo -u www-data php /var/www/moodle/admin/cli/purge_caches.php
  echo "MOODLE_SYNC_COMPLETE"
fi

if [ -d /var/www/iomad/public ] && { [ "${2:-}" = "--sync-iomad" ] || [ "${2:-}" = "--sync-all" ] || git -C /var/www/yerh diff --name-only "$PREV_HEAD" HEAD -- deploy/iomad/ deploy/moodle/local/yerhsso/pix/ | grep -q .; }; then
  mkdir -p /var/www/iomad/public/local/yerhschools/pix
  cp -a /var/www/yerh/deploy/iomad/local/yerhschools/. /var/www/iomad/public/local/yerhschools/
  if [ -d /var/www/yerh/deploy/moodle/local/yerhsso/pix ]; then
    cp -a /var/www/yerh/deploy/moodle/local/yerhsso/pix/. /var/www/iomad/public/local/yerhschools/pix/
  fi
  chown -R www-data:www-data /var/www/iomad/public/local/yerhschools
  sudo -u www-data php /var/www/iomad/admin/cli/upgrade.php --non-interactive
  sudo -u www-data php /var/www/yerh/deploy/iomad/apply-iomad-school-theme.php /var/www/iomad
  sudo -u www-data php /var/www/iomad/admin/cli/purge_caches.php
  echo "IOMAD_SYNC_COMPLETE"
fi

echo "DEPLOY_COMPLETE branch=$BRANCH"
