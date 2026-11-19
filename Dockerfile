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


# 公開檔（public/ + Vite 產出）先在這裡排好、設好權限，web 階段一次複製過去。
# 不在 web 階段 chmod -R：對前一層的檔案改權限會把整份複製成新的一層，大小變兩倍。
FROM alpine:3.22 AS public-files

COPY public /out/public
COPY --from=frontend /app/public/build /out/public/build

# 上傳檔走 public/storage → storage/app/public。
# 權限：nginx worker 不是 root，本機檔案若是 0600/0700，少了 chmod 靜態檔會 403
RUN ln -sfn ../storage/app/public /out/public/storage \
    && mkdir -p /out/storage/app/public \
    && chmod -R u=rwX,go=rX /out


# nginx：只服務 public/ 的靜態檔，PHP 請求轉給 app（PHP-FPM）。
# docker build --target web -t cgwebframework-web .
FROM nginx:1.29-alpine AS web

# 模板由映像的 20-envsubst-on-templates.sh 在啟動時展開成 conf.d/default.conf。
# PHP_FPM_HOST 在 compose 是服務名 app；Zeabur 等平台要改成 PHP-FPM 服務的內部主機名
ENV PHP_FPM_HOST=app \
    PHP_FPM_PORT=9000 \
    NGINX_ENTRYPOINT_LOCAL_RESOLVERS=1 \
    NGINX_ENVSUBST_FILTER='^(PHP_FPM_|NGINX_LOCAL_RESOLVERS$)'
RUN rm -f /etc/nginx/conf.d/default.conf
COPY docker/nginx.conf.template /etc/nginx/templates/default.conf.template
COPY --from=public-files /out /var/www/html

EXPOSE 80


# PHP 執行環境：基礎映像 + 擴充。app 與 runtime 兩個階段共用，擴充只編一次。
FROM php:8.5-fpm-alpine AS php-base

# 編譯期套件裝在 .build-deps，裝完擴充後整批移除；只留下執行期需要的函式庫
RUN apk add --no-cache \
        freetype \
        icu-libs \
        libjpeg-turbo \
        libpng \
        libpq \
        libzip \
        su-exec \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        freetype-dev \
        icu-dev \
        libjpeg-turbo-dev \
        libpng-dev \
        libzip-dev \
        linux-headers \
        postgresql-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        exif \
        gd \
        intl \
        pcntl \
        pdo_mysql \
        pdo_pgsql \
        zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps \
    && rm -rf /tmp/pear \
    && php -m | grep -qi '^Zend OPcache$' \
    # 官方映像的 /var/www/html 是 www-data 1777；程式根目錄要 root 擁有、其他人唯讀。
    # 在這裡改，之後 COPY --from=app 進來的目錄才不會沿用 1777
    && chown root:root /var/www/html \
    && chmod 755 /var/www/html

COPY docker/php.ini /usr/local/etc/php/conf.d/99-cgwebframework.ini


# 組裝程式碼：autoload、套件探索、view 快取、權限都在這一階段做完。
# composer 只在這裡用，不進最終映像。
FROM php-base AS app

ENV APP_ENV=production \
    APP_DEBUG=false \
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


# PHP-FPM（預設建置目標）：Laravel 程式碼與 PHP 執行環境，監聽 9000。
# 程式碼從 app 階段一次複製過來（含權限與擁有者），沒有被改寫而重複的層。
FROM php-base AS runtime

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    LOG_LEVEL=info \
    OTEL_SDK_DISABLED=true

WORKDIR /var/www/html

COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-cgwebframework.conf
COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/cgwebframework-entrypoint
COPY --from=app /var/www/html /var/www/html

EXPOSE 9000

ENTRYPOINT ["cgwebframework-entrypoint"]
CMD ["php-fpm"]
