# Dockerfile para Railway + Neon (PostgreSQL) — tuning
FROM php:8.2-apache

# Fix warning de ServerName y habilitar mod_rewrite
RUN a2enmod rewrite && echo "ServerName localhost" >> /etc/apache2/apache2.conf

# Instalar extensiones PDO para PostgreSQL (y MySQL opcional)
RUN apt-get update && apt-get install -y libpq-dev \
    && docker-php-ext-install pdo pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*

# escuchar en 8080 (Railway friendly)
ENV APACHE_LISTEN=8080
RUN sed -i "s/Listen 80/Listen ${APACHE_LISTEN}/" /etc/apache2/ports.conf && \
    sed -i "s/:80>/:${APACHE_LISTEN}>/" /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html
COPY . /var/www/html/

# Permisos y uploads
RUN chown -R www-data:www-data /var/www/html && \
    mkdir -p /var/www/html/uploads && chown -R www-data:www-data /var/www/html/uploads

EXPOSE 8080
CMD ["apache2-foreground"]
