FROM php:8.3-apache

COPY . /var/www/html/

RUN docker-php-ext-install mbstring pdo_mysql \
    && mkdir -p /var/www/html/assets/uploads \
    && chown -R www-data:www-data /var/www/html/assets/uploads

COPY docker/php/uploads.ini /usr/local/etc/php/conf.d/uploads.ini
