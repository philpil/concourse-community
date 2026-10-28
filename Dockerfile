FROM php:8.4.27-fpm-alpine3.24 AS runtime
RUN apk upgrade --no-cache \
    && apk add --no-cache nginx oniguruma sqlite-libs \
    && apk add --no-cache --virtual .concourse-build $PHPIZE_DEPS oniguruma-dev sqlite-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql pdo_sqlite mbstring \
    && apk del .concourse-build
COPY deploy/php-security.ini /usr/local/etc/php/conf.d/zz-concourse-security.ini
COPY deploy/nginx.conf /etc/nginx/http.d/default.conf
COPY deploy/fpm.conf /usr/local/etc/php-fpm.d/zz-concourse.conf
COPY deploy/start-container.sh /usr/local/bin/start-concourse
WORKDIR /var/www/html
COPY . .
RUN mkdir -p config storage/sessions storage/uploads storage/logs storage/cache \
    && chown -R www-data:www-data config storage \
    && chmod 700 config storage \
    && chmod 755 /usr/local/bin/start-concourse \
    && php -r 'require "app/bootstrap.php"; Concourse\Support\Runtime::enforce();' \
    && nginx -t && php-fpm -t
EXPOSE 80
CMD ["/usr/local/bin/start-concourse"]

# Editor tooling is only installed in the opt-in development target.
FROM runtime AS development
RUN apk add --no-cache bash git libstdc++ curl procps openssh-client gcompat

FROM runtime AS production
