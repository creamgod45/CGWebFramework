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


# nginx：只服務 public/ 的靜態檔，PHP 請求轉給 app（PHP-FPM）。
# docker build --target web -t cgwebframework-web .
FROM nginx:1.29-alpine AS web

COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY public /var/www/html/public
COPY --from=frontend /app/public/build /var/www/html/public/build

# 上傳檔走 public/storage → storage/app/public；compose 會把同一份 storage 唯讀掛進來
RUN ln -sfn ../storage/app/public /var/www/html/public/storage \
    && mkdir -p /var/www/html/storage/app/public

EXPOSE 80


# PHP-FPM（預設建置目標）：Laravel 程式碼與 PHP 執行環境，監聽 9000。
FROM php:8.5-fpm-alpine AS runtime

ENV APP_ENV=production \
    APP_DEBUG=false \
    COMPOSER_ALLOW_SUPERUSER=1

# 編譯期套件裝在 .build-deps，裝完擴充後整批移除；只留下執行期需要的函式庫
RUN apk add --no-cache \
        freetype \
        icu-libs \
        libjpeg-turbo \
        libpng \
        libpq \
        libzip \
        su-exec \
        unzip \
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
    && php -m | grep -qi '^Zend OPcache$'

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=frontend /app/public/build ./public/build
COPY docker/php.ini /usr/local/etc/php/conf.d/99-cgwebframework.ini
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-cgwebframework.conf
COPY docker/entrypoint.sh /usr/local/bin/cgwebframework-entrypoint

ENV LOG_CHANNEL=stderr \
    LOG_LEVEL=info \
    OTEL_SDK_DISABLED=true

# 建置（以 root 執行，只有 artisan 的 package:discover / view:cache 會寫檔）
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
    && chmod +x /usr/local/bin/cgwebframework-entrypoint

# 權限配置（Laravel 標準做法）
#   1. 程式碼：root 擁有，其他人唯讀（目錄 755、檔案 644，原本可執行的維持可執行），
#      www-data 無法改寫程式碼，也不受本機檔案權限（例如 0600）影響
#   2. 只有 storage 與 bootstrap/cache 給 www-data 寫入：目錄 2775（setgid）、檔案 664
RUN chown root:root /var/www/html \
    && chmod -R u=rwX,go=rX /var/www/html \
    && chown -R www-data:www-data storage bootstrap/cache \
    && find storage bootstrap/cache -type d -exec chmod 2775 {} + \
    && find storage bootstrap/cache -type f -exec chmod 664 {} +

EXPOSE 9000

ENTRYPOINT ["cgwebframework-entrypoint"]
CMD ["php-fpm"]
