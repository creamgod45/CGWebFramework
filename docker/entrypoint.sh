#!/bin/sh
set -eu

cd /var/www/html

mkdir -p \
    bootstrap/cache \
    storage/app/private \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs

if [ -z "${APP_KEY:-}" ]; then
    key_file="storage/app/.app-key"

    if [ ! -s "$key_file" ]; then
        umask 077
        php artisan key:generate --show --no-ansi > "$key_file"
    fi

    APP_KEY="$(tr -d '\r\n' < "$key_file")"
    export APP_KEY
fi

if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ]; then
    DB_DATABASE="${DB_DATABASE:-/var/www/html/storage/app/database.sqlite}"
    export DB_DATABASE

    if [ "$DB_DATABASE" != ":memory:" ]; then
        database_directory="$(dirname "$DB_DATABASE")"

        mkdir -p "$database_directory"
        touch "$DB_DATABASE"
        chown www-data:www-data "$database_directory" "$DB_DATABASE"
    fi
fi

chown -R www-data:www-data bootstrap/cache storage

php artisan storage:link --force --no-interaction

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php artisan migrate --force --no-interaction
fi

exec "$@"
