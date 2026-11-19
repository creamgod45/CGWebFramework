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

# 與 Dockerfile 相同的寫入權限配置。storage 常被 volume / bind mount 蓋掉，
# 所以每次啟動都要重新套用，不能只靠建置時設定。
fix_permissions() {
    chown -R www-data:www-data bootstrap/cache storage
    find bootstrap/cache storage -type d -exec chmod 2775 {} +
    find bootstrap/cache storage -type f -exec chmod 664 {} +
}

fix_permissions

# artisan 一律用 www-data 執行，產生的檔案（快取、log、sqlite）才不會變成 root 的
artisan() {
    su-exec www-data php artisan "$@"
}

if [ -z "${APP_KEY:-}" ]; then
    key_file="storage/app/.app-key"

    if [ ! -s "$key_file" ]; then
        umask 077
        artisan key:generate --show --no-ansi > "$key_file"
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

fix_permissions

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    artisan migrate --force --no-interaction
fi

# 伺服器（與覆寫的指令，例如 queue:work）以 www-data 執行：上傳檔、快取、log
# 才會是 www-data 的，跟 artisan 產生的檔案一致。容器本身不是 root 時就直接執行
if [ "$(id -u)" = "0" ]; then
    exec su-exec www-data "$@"
fi

exec "$@"
