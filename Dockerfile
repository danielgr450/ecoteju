FROM php:8.3-apache

RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public

RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' \
    /etc/apache2/sites-available/*.conf \
    /etc/apache2/apache2.conf \
    /etc/apache2/conf-available/*.conf

COPY serviciosecoteju/comun.php /var/www/html/comun.php
COPY serviciosecoteju/conexion.php /var/www/html/conexion.php
COPY serviciosecoteju/public/ /var/www/html/public/

EXPOSE 80
