#!/bin/bash
# Update Kairos ERP on Hostinger after `git pull` (run from the app folder, over SSH or a one-off cron job).
# Usage: bash scripts/hostinger-deploy.sh
set -u
cd "$(dirname "$0")/.." || exit 1
export PATH=/opt/alt/php83/usr/bin:$PATH
PHP=/opt/alt/php83/usr/bin/php
echo "=== deploy $(date -Is) $(git log --oneline -1) ==="
$PHP artisan down --retry=15 || true
COMPOSER=$(command -v composer || ls /usr/local/bin/composer /usr/bin/composer /opt/alt/php83/usr/bin/composer 2>/dev/null | head -1)
$PHP $COMPOSER install --no-dev --optimize-autoloader --no-interaction --no-progress 2>&1 | tail -n 5
# Back up the database first; stop the deploy if the backup fails.
if ! $PHP artisan kairos:backup; then echo "backup failed, deploy stopped"; $PHP artisan up; exit 1; fi
$PHP artisan migrate --force
# Roles and permissions: idempotent, never overwrites toggles made in Roles & Permissions.
$PHP artisan db:seed --class=RoleSeeder --force
# First Phase 2 deploy only: start with the Essentials module set (marker file makes this one-time).
$PHP artisan kairos:modules essentials --once
[ -e public/storage ] || ln -s ../storage/app/public public/storage
chmod -R ug+rwX storage bootstrap/cache
$PHP artisan optimize:clear >/dev/null
$PHP artisan filament:optimize
$PHP artisan optimize
$PHP artisan up
echo "=== done $(date -Is) ==="
