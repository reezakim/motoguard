# syntax=docker/dockerfile:1
# Referensi awal; Claude Code menyesuaikan di S0-02. Satu image untuk app, worker, simulator.
FROM composer:2 AS vendor
# dev: build arg COMPOSER_NO_DEV=0 agar PHPUnit dkk ikut terpasang
ARG COMPOSER_NO_DEV=1
ENV COMPOSER_NO_DEV=${COMPOSER_NO_DEV}
WORKDIR /app
COPY composer.json composer.lock* ./
RUN composer install --no-scripts --no-interaction --prefer-dist --optimize-autoloader

FROM php:8.5-apache AS runtime
RUN docker-php-ext-install pdo_mysql opcache \
 && a2enmod rewrite headers remoteip \
 && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && printf "expose_php=Off\nsession.use_strict_mode=1\ndate.timezone=UTC\n" > "$PHP_INI_DIR/conf.d/motoguard.ini"
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
WORKDIR /var/www/app
COPY --from=vendor /app/vendor ./vendor
COPY --chown=www-data:www-data . .
EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s \
  CMD php -r 'exit(@file_get_contents("http://127.0.0.1/healthz") ? 0 : 1);'
ENTRYPOINT ["sh", "docker/entrypoint.sh"]
CMD ["apache2-foreground"]
