FROM php:8.4-apache
RUN apt-get update && apt-get install -y --no-install-recommends libonig-dev libsqlite3-dev \
    && docker-php-ext-install pdo_mysql pdo_sqlite mbstring \
    && a2enmod rewrite headers \
    && sed -ri 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/*.conf \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /var/www/html
COPY --chown=www-data:www-data . .
RUN mkdir -p config storage/sessions storage/uploads storage/logs storage/cache \
    && chown -R www-data:www-data config storage \
    && chmod 700 config storage
EXPOSE 80
