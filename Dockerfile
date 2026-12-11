FROM php:8.4-apache

# Install system dependencies and PHP extensions (MySQL + SQLite)
RUN apt-get update && apt-get install -y --no-install-recommends \
        libsqlite3-dev \
    && docker-php-ext-install pdo_mysql pdo_sqlite \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

# Set Apache DocumentRoot to /var/www/html/public
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

WORKDIR /var/www/html
COPY . /var/www/html

# Ensure database directory exists and is writable for SQLite
RUN mkdir -p /var/www/html/database \
    && chown -R www-data:www-data /var/www/html/database

# Render injects $PORT (default 10000); configure Apache to listen on it
CMD sh -c 'PORT=${PORT:-80}; sed -i "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf && sed -i "s/:80/:${PORT}/g" /etc/apache2/sites-available/000-default.conf && apache2-foreground'
