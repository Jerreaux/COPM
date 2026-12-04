FROM php:8.4-apache

# Ekstensi PostgreSQL untuk PDO (butuh header libpq saat kompilasi).
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install pdo_pgsql \
    && a2dismod -f autoindex \
    && printf 'ServerName localhost\n' > /etc/apache2/conf-available/copm.conf \
    && a2enconf copm \
    && rm -rf /var/lib/apt/lists/*

# Document root diarahkan ke folder public/.
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' \
        /etc/apache2/sites-available/*.conf \
        /etc/apache2/apache2.conf \
        /etc/apache2/conf-available/*.conf

COPY docker/php.ini /usr/local/etc/php/conf.d/copm.ini
COPY . /var/www/html

# Folder data aplikasi tidak perlu ditulis container; kode dijalankan apa adanya.
WORKDIR /var/www/html
EXPOSE 80
