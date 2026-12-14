# syntax=docker/dockerfile:1
# Satu image untuk app (Apache), worker, simulator.
FROM composer:2 AS vendor
# dev: build arg COMPOSER_NO_DEV=0 agar PHPUnit dkk ikut terpasang
ARG COMPOSER_NO_DEV=1
ENV COMPOSER_NO_DEV=${COMPOSER_NO_DEV}
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-scripts --no-autoloader --no-interaction --prefer-dist \
    --ignore-platform-req=ext-pdo_mysql --ignore-platform-req=ext-gd

FROM php:8.5-apache AS runtime
ENV TRUSTED_PROXY_CIDR=172.16.0.0/12
ENV PRIVATE_STORAGE_DIR=/var/lib/motoguard/private
RUN apt-get update \
 && apt-get install -y --no-install-recommends libjpeg62-turbo-dev libpng-dev libwebp-dev age \
 && docker-php-ext-configure gd --with-jpeg --with-webp \
 && docker-php-ext-install pdo_mysql pcntl gd \
 && rm -rf /var/lib/apt/lists/* \
 && a2enmod rewrite headers remoteip \
 && mkdir -p /var/lib/motoguard/private \
 && chown www-data:www-data /var/lib/motoguard/private \
 && chmod 700 /var/lib/motoguard/private \
 && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && printf "expose_php=Off\nsession.use_strict_mode=1\nsession.use_only_cookies=1\nsession.use_trans_sid=0\nsession.cookie_httponly=1\nsession.cookie_samesite=Lax\nupload_max_filesize=6M\npost_max_size=8M\ndate.timezone=UTC\nopcache.enable=1\nopcache.enable_cli=0\n" \
    > "$PHP_INI_DIR/conf.d/motoguard.ini"
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
WORKDIR /var/www/app
COPY --from=vendor /app/vendor ./vendor
COPY --chown=www-data:www-data . .
RUN composer dump-autoload --optimize --no-interaction --ignore-platform-req=ext-pdo_mysql --ignore-platform-req=ext-gd 2>&1 | tail -1
EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s \
  CMD php -r 'exit(@file_get_contents("http://127.0.0.1/healthz") ? 0 : 1);'
ENTRYPOINT ["sh", "docker/entrypoint.sh"]
CMD ["apache2-foreground"]
