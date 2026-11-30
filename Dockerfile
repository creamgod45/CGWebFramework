# syntax=docker/dockerfile:1.7

FROM composer:2 AS vendor

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-autoloader \
    --no-interaction \
    --no-progress \
    --no-scripts \
    --prefer-dist \
    --ignore-platform-reqs


FROM node:22-bookworm-slim AS frontend

WORKDIR /app

COPY package.json package-lock.json .npmrc ./
RUN npm ci --ignore-scripts

COPY vite.config.js ./
COPY resources ./resources
COPY --from=vendor /app/vendor ./vendor
RUN npm run build


# PHP 執行環境：FrankenPHP（Caddy + PHP 同一個行程，直接講 HTTP）+ 擴充。
# app 與 runtime 兩個階段共用，擴充只裝一次。
FROM dunglas/frankenphp:php8.5-alpine AS php-base

# install-php-extensions 會自己裝編譯期套件、裝完再移除。
# 兩個開關讓執行期函式庫跟原本 php:8.5-fpm-alpine 的版本一致，不多帶幾十 MB：
#   IPE_ICU_EN_ONLY     intl 只帶英文 ICU 資料（完整資料約 30 MB）
#   IPE_GD_WITHOUTAVIF  gd 不支援 AVIF（省掉 aom / dav1d / libavif）
RUN IPE_ICU_EN_ONLY=1 IPE_GD_WITHOUTAVIF=1 install-php-extensions \
        bcmath \
        exif \
        gd \
        intl \
        pcntl \
        pdo_mysql \
        pdo_pgsql \
        redis \
        zip \
    && apk add --no-cache su-exec \
    && php -m | grep -qi '^Zend OPcache$' \
    # 伺服器以 www-data 執行，聽 8080（非特權埠，不需要 root）。
    # 不用 setcap 綁 80：它會改寫 55 MB 的 frankenphp 執行檔，整份複製成新的一層
    && chown -R www-data:www-data /data/caddy /config/caddy \
    # 程式根目錄要 root 擁有、其他人唯讀
    && mkdir -p /var/www/html \
    && chown root:root /var/www/html \
    && chmod 755 /var/www/html

COPY docker/php.ini $PHP_INI_DIR/conf.d/99-cgwebframework.ini


# 組裝程式碼：autoload、套件探索、view 快取、權限都在這一階段做完。
# composer 只在這裡用，不進最終映像。
FROM php-base AS app

# LOG_CHANNEL / OTEL_SDK_DISABLED 要跟 runtime 一致：package:discover 會啟動整個框架，
# 少了 OTEL_SDK_DISABLED，OpenTelemetry 的 logger 綁定在建置時就會失敗
ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    LOG_LEVEL=info \
    OTEL_SDK_DISABLED=true \
    COMPOSER_ALLOW_SUPERUSER=1

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=frontend /app/public/build ./public/build

RUN rm -f .env \
    && mkdir -p \
        bootstrap/cache \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
    && composer dump-autoload --no-dev --no-interaction --no-scripts --classmap-authoritative \
    && php artisan package:discover --ansi \
    && php artisan view:cache \
    && ln -sfn ../storage/app/public public/storage \
    # 權限配置（Laravel 標準做法）
    #   1. 程式碼：root 擁有，其他人唯讀（目錄 755、檔案 644，原本可執行的維持可執行），
    #      www-data 無法改寫程式碼，也不受本機檔案權限（例如 0600）影響
    #   2. 只有 storage 與 bootstrap/cache 給 www-data 寫入：目錄 2775（setgid）、檔案 664
    && chown root:root /var/www/html \
    && chmod -R u=rwX,go=rX /var/www/html \
    && chown -R www-data:www-data storage bootstrap/cache \
    && find storage bootstrap/cache -type d -exec chmod 2775 {} + \
    && find storage bootstrap/cache -type f -exec chmod 664 {} +


# 預設建置目標：單一容器，聽 HTTP 8080（可用 PORT 改）。
# 程式碼從 app 階段一次複製過來（含權限與擁有者），沒有被改寫而重複的層。
FROM php-base AS runtime

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    LOG_LEVEL=info \
    OTEL_SDK_DISABLED=true

WORKDIR /var/www/html

COPY docker/Caddyfile /etc/caddy/Caddyfile
COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/cgwebframework-entrypoint
COPY --from=app /var/www/html /var/www/html

EXPOSE 8080

ENTRYPOINT ["cgwebframework-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
