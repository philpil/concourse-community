FROM php:8.4.27-apache
RUN apt-get update && DEBIAN_FRONTEND=noninteractive apt-get upgrade -y --no-install-recommends && apt-get install -y --no-install-recommends libonig-dev libsqlite3-dev \
    && docker-php-ext-install pdo_mysql pdo_sqlite mbstring \
    && a2enmod rewrite headers \
    && sed -ri 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/*.conf \
    && rm -rf /var/lib/apt/lists/*
COPY deploy/php-security.ini /usr/local/etc/php/conf.d/zz-concourse-security.ini
COPY deploy/apache-security.conf /etc/apache2/conf-enabled/concourse-security.conf
WORKDIR /var/www/html
COPY . .
RUN mkdir -p config storage/sessions storage/uploads storage/logs storage/cache \
    && chown -R www-data:www-data config storage \
    && chmod 700 config storage
RUN php -r 'require "app/bootstrap.php"; Concourse\Support\Runtime::enforce();'
EXPOSE 80
