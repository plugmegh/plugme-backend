#!/bin/sh
# Prepares the backend before the other services start. Safe to run again.
set -e

[ -f .env ] || cp .env.example .env
composer install --no-interaction
grep -q '^APP_KEY=.' .env || php artisan key:generate
php artisan migrate --force
