FROM php:8.2-apache

RUN apt-get update && apt-get install -y \
    libzip-dev \
    unzip \
    git \
    curl \
    cron \
    libicu-dev \
    && docker-php-ext-install mysqli pdo pdo_mysql intl

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# 🔥 ACTIVAR MÓDULOS
RUN a2enmod rewrite headers

# 🔥 DOCUMENT ROOT
ENV APACHE_DOCUMENT_ROOT /var/www/html/public

# 🔥 CAMBIAR DOCUMENT ROOT + PERMITIR .htaccess
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
 && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf \
 && echo "<Directory /var/www/html/public>\nAllowOverride All\nRequire all granted\n</Directory>" >> /etc/apache2/apache2.conf

WORKDIR /var/www/html

COPY . .

RUN composer install

RUN chown -R www-data:www-data /var/www/html/writable

# 🔥 DIGEST DIARIO POR EMAIL (cron)
COPY crontab /etc/cron.d/digest
RUN chmod 0644 /etc/cron.d/digest

COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

EXPOSE 80

CMD ["/usr/local/bin/docker-entrypoint.sh"]