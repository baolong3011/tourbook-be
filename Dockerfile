FROM php:8.3-apache-bookworm AS runtime
RUN apt-get update && apt-get install -y --no-install-recommends \
        ca-certificates libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j2 gd pdo_mysql opcache \
    && a2enmod rewrite \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /var/www/html

FROM runtime AS build
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
RUN apt-get update && apt-get install -y --no-install-recommends unzip
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-progress --no-scripts --no-autoloader
COPY . .
RUN mkdir -p bootstrap/cache storage/logs \
    && mkdir -p storage/framework/views storage/framework/sessions storage/framework/cache/data storage/app/public storage/app/private \
    && composer dump-autoload --no-dev --optimize --no-interaction \
    && composer check-platform-reqs --no-dev \
    && test ! -e .env && test ! -e public/storage

FROM runtime
COPY --from=build /var/www/html/ ./
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-tourbook.ini
COPY docker/site.conf /etc/apache2/sites-available/000-default.conf
RUN printf '%s\n' 'Listen 0.0.0.0:${PORT}' > /etc/apache2/ports.conf \
    && ln -s ../storage/app/public public/storage \
    && chown -R www-data:www-data bootstrap/cache storage \
    && sed -i 's/\r$//' docker/start.sh \
    && chmod 755 docker/start.sh
ENV PORT=10000 APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr \
    DB_CONNECTION=mysql DB_PORT=4000 DB_DATABASE=tourbook_db DB_SESSION_TIMEZONE=+07:00 \
    MYSQL_ATTR_SSL_CA=/etc/ssl/certs/ca-certificates.crt \
    CACHE_STORE=database SESSION_DRIVER=database SESSION_SECURE_COOKIE=true \
    QUEUE_CONNECTION=sync MAIL_MAILER=array VNPAY_ENABLED=false SEPAY_ENABLED=false
EXPOSE 10000
RUN sh -n docker/start.sh && apache2ctl -t \
    && php -l docker/preflight.php \
    && php -r 'require "vendor/autoload.php"; if (!extension_loaded("pdo_mysql") || !extension_loaded("gd") || !is_readable(getenv("MYSQL_ATTR_SSL_CA"))) exit(1);'
CMD ["/var/www/html/docker/start.sh"]
