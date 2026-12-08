# HPYSync (Mitra POS HPY) - Laravel 11, PHP 8.3, Apache
# Tahap 1: dependensi PHP
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts

# Tahap 2: image aplikasi
FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libzip-dev unzip libicu-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev default-mysql-client \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_mysql zip bcmath opcache intl gd \
    && a2enmod rewrite headers setenvif \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-hpysync.ini
COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/entrypoint.sh /usr/local/bin/hpysync-entrypoint
RUN chmod +x /usr/local/bin/hpysync-entrypoint

WORKDIR /var/www/html
COPY --from=vendor /app /var/www/html
RUN rm -rf docker .git .github tests node_modules \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views \
                storage/logs storage/app/public bootstrap/cache public/images/products \
    && chown -R www-data:www-data storage bootstrap/cache public/images

EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --retries=3 \
    CMD php -r 'exit(@file_get_contents("http://127.0.0.1/up") === false ? 1 : 0);'

ENTRYPOINT ["hpysync-entrypoint"]
CMD ["apache2-foreground"]
