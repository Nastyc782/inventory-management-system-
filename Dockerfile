FROM php:8.2-apache

RUN apt-get update \
    && DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends libonig-dev mariadb-server mariadb-client \
    && docker-php-ext-install pdo_mysql mbstring \
    && a2enmod rewrite headers \
    && printf 'ServerName localhost\n' > /etc/apache2/conf-available/servername.conf \
    && a2enconf servername \
    && sed -ri 's/^Listen 80$/Listen 10000/' /etc/apache2/ports.conf \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

COPY . /var/www/html
COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/start.sh /usr/local/bin/inventory-start

RUN chmod +x /usr/local/bin/inventory-start \
    && mkdir -p /var/www/html/storage/uploads/products /var/www/html/storage/logs \
    && chown -R www-data:www-data /var/www/html/storage

ENV PORT=10000
EXPOSE 10000

CMD ["inventory-start"]
