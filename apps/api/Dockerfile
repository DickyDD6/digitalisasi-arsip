FROM php:8.2-fpm-alpine@sha256:f5eed055ea05d8b1d035a8452b2482b1b56421cc10d51bdc00b0d3b40f1ccdcc

ENV APP_ENV=production \
    COMPOSER_ALLOW_SUPERUSER=1

# Paket runtime saja. Paket build dipasang sementara lalu dihapus.
RUN apk add --no-cache \
        nginx supervisor \
        libpng libxml2 oniguruma libzip icu-libs freetype libjpeg-turbo \
    && apk add --no-cache --virtual .build-deps \
        git curl unzip \
        libpng-dev libxml2-dev oniguruma-dev libzip-dev icu-dev freetype-dev libjpeg-turbo-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql mbstring exif pcntl bcmath gd zip intl opcache \
    && apk del .build-deps \
    && rm -rf /var/cache/apk/* /tmp/*

WORKDIR /var/www/html

COPY --from=composer:2@sha256:d301f89c4b4af25be5c735b80cac42e3caaa06c638006b10fa81ab39c4d92646 /usr/bin/composer /usr/bin/composer

COPY . .

RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-progress \
    && rm -f /usr/bin/composer \
    && rm -rf /root/.composer /tmp/*

COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/supervisord.conf /etc/supervisord.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-production.ini
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/www.conf

# Source code milik root (read-only untuk web user). Hanya storage dan
# bootstrap/cache yang dapat ditulis oleh www-data.
RUN mkdir -p \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
        /tmp/nginx /tmp/supervisor \
    && chown -R root:root /var/www/html \
    && chmod -R u=rwX,go=rX /var/www/html \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R u=rwX,g=rX,o= storage bootstrap/cache \
    && chown -R www-data:www-data /tmp/nginx /tmp/supervisor

USER www-data

EXPOSE 10000

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD wget -q -O /dev/null http://127.0.0.1:10000/up || exit 1

CMD ["/usr/bin/supervisord", "-c", "/etc/supervisord.conf"]
