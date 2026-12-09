# syntax=docker/dockerfile:1
# Satu image untuk app (Apache), worker, simulator.
FROM composer:2 AS vendor
# dev: build arg COMPOSER_NO_DEV=0 agar PHPUnit dkk ikut terpasang
ARG COMPOSER_NO_DEV=1
ENV COMPOSER_NO_DEV=${COMPOSER_NO_DEV}
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-scripts --no-autoloader --no-interaction --prefer-dist \
    --ignore-platform-req=ext-pdo_mysql

FROM php:8.5-apache AS runtime
ENV TRUSTED_PROXY_CIDR=172.16.0.0/12
RUN docker-php-ext-install pdo_mysql pcntl \
 && a2enmod rewrite headers remoteip \
 && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && printf "expose_php=Off\nsession.use_strict_mode=1\nsession.cookie_httponly=1\nsession.cookie_samesite=Lax\ndate.timezone=UTC\nopcache.enable=1\nopcache.enable_cli=0\n" \
    > "$PHP_INI_DIR/conf.d/motoguard.ini"
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
WORKDIR /var/www/app
COPY --from=vendor /app/vendor ./vendor
COPY --chown=www-data:www-data . .
RUN composer dump-autoload --optimize --no-interaction --ignore-platform-req=ext-pdo_mysql 2>&1 | tail -1
EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s \
  CMD php -r 'exit(@file_get_contents("http://127.0.0.1/healthz") ? 0 : 1);'
ENTRYPOINT ["sh", "docker/entrypoint.sh"]
CMD ["apache2-foreground"]
