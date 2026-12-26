FROM php:8.6-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libonig-dev \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod headers rewrite \
    && docker-php-ext-install mbstring pdo_mysql

COPY docker/apache/000-default.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php/uploads.ini /usr/local/etc/php/conf.d/uploads.ini

WORKDIR /var/www/html

COPY config/ /var/www/html/config/
COPY src/ /var/www/html/src/
COPY public/ /var/www/html/public/
COPY storage/ /var/www/html/storage/

RUN mkdir -p /var/www/html/public/assets/uploads \
        /var/www/html/storage/uploads/requests \
        /var/www/html/storage/logs \
    && chown -R www-data:www-data /var/www/html/public/assets/uploads /var/www/html/storage
