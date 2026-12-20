FROM php:8.4-fpm-alpine

RUN apk add --no-cache libcurl oniguruma zlib \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        linux-headers \
        curl-dev \
        oniguruma-dev \
        zlib-dev \
    && docker-php-ext-install -j$(nproc) pdo_mysql pcntl opcache \
    && (php -m | grep -qi '^curl$' || docker-php-ext-install -j$(nproc) curl) \
    && (php -m | grep -qi '^mbstring$' || docker-php-ext-install -j$(nproc) mbstring) \
    && pecl install redis apcu \
    && docker-php-ext-enable redis apcu opcache \
    && apk del .build-deps \
    && rm -rf /tmp/pear

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/uploderbot
COPY . /var/www/uploderbot

RUN mkdir -p storage/logs storage/locks storage/db storage/tmp storage/backups storage/cache \
    && composer dump-autoload --optimize --no-dev \
    && chown -R www-data:www-data /var/www/uploderbot \
    && chmod 750 /var/www/uploderbot
