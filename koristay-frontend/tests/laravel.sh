#!/usr/bin/env bash
set -eu
cd ../koristay-backend
db=$(mktemp --suffix=.sqlite)
trap 'rm -f -- "$db"' EXIT
export APP_ENV=testing APP_DEBUG=false APP_CONFIG_CACHE="$db.config" DB_CONNECTION=sqlite DB_DATABASE="$db" DB_URL="" CACHE_STORE=array SESSION_DRIVER=array MAIL_MAILER=array QUEUE_CONNECTION=sync
export APP_KEY="base64:$(openssl rand -base64 32)"
php artisan migrate --seed --no-interaction
php -S 127.0.0.1:4120 -t public public/index.php
