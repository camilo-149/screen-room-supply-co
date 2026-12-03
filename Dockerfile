FROM php:8.3-apache

# Install PostgreSQL PDO driver and cURL (required for Brevo API emails)
RUN apt-get update && apt-get install -y \
    libpq-dev \
    libcurl4-openssl-dev \
    && docker-php-ext-install pdo pdo_pgsql curl \
    && rm -rf /var/lib/apt/lists/*

# Set Apache DocumentRoot to /var/www/html/public
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

# Enable mod_rewrite and allow image uploads in public/images/products
COPY . /var/www/html/
RUN a2enmod rewrite \
    && mkdir -p /var/www/html/public/images/products \
    && chown -R www-data:www-data /var/www/html/public/images/products

EXPOSE 80