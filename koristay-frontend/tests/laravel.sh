#!/usr/bin/env bash
set -eu
cd ../koristay-backend
db=$(mktemp --suffix=.sqlite)
trap 'rm -f -- "$db"' EXIT
export SITES_DOMAIN=example APP_ENV=testing APP_DEBUG=false APP_CONFIG_CACHE="$db.config" DB_CONNECTION=sqlite DB_DATABASE="$db" DB_URL="" CACHE_STORE=array SESSION_DRIVER=array MAIL_MAILER=array QUEUE_CONNECTION=sync
export APP_KEY="base64:$(openssl rand -base64 32)"
php artisan migrate --seed --no-interaction
# Give the second owner a staff membership only in this disposable SQLite database.
php <<'PHP'
<?php
$db = new PDO('sqlite:'.getenv('DB_DATABASE'));
$db->exec("INSERT INTO tenant_members (ulid, tenant_id, user_id)
    SELECT '01J00000000000000000000001', t.id, u.id FROM tenants t CROSS JOIN users u
    WHERE t.slug = 'kori-canggu' AND u.email = 'owner@ubudjungle.test'");
PHP
php -S 127.0.0.1:4120 -t public public/index.php
