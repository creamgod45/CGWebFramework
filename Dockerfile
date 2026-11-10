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


FROM php:8.4-apache-bookworm AS runtime

ENV APP_ENV=production \
    APP_DEBUG=false \
    APACHE_DOCUMENT_ROOT=/var/www/html/public \
    COMPOSER_ALLOW_SUPERUSER=1

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libcurl4-openssl-dev \
        libfreetype6-dev \
        libicu-dev \
        libjpeg62-turbo-dev \
        libonig-dev \
        libpng-dev \
        libpq-dev \
        libsqlite3-dev \
        libxml2-dev \
        libzip-dev \
        unzip \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        curl \
        dom \
        exif \
        gd \
        intl \
        mbstring \
        opcache \
        pcntl \
        pdo_mysql \
        pdo_pgsql \
        pdo_sqlite \
        simplexml \
        xmlreader \
        zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && a2enmod expires headers rewrite \
    && rm -rf /tmp/pear

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=frontend /app/public/build ./public/build
COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/99-cgwebframework.ini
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

EXPOSE 80

ENTRYPOINT ["cgwebframework-entrypoint"]
CMD ["apache2-foreground"]
