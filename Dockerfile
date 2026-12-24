FROM php:8.4-fpm-alpine

RUN apk add --no-cache nginx libpq libzip unzip \
 && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS postgresql-dev libzip-dev \
 && docker-php-ext-install pdo_pgsql opcache zip \
 && apk del .build-deps \
 && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader

COPY . .
RUN mkdir -p storage/framework/cache/data storage/framework/sessions \
             storage/framework/views storage/logs bootstrap/cache \
 && composer dump-autoload --no-dev --optimize

COPY docker/render/nginx.conf /etc/nginx/http.d/default.conf
COPY docker/render/www.conf /usr/local/etc/php-fpm.d/zz-render.conf
COPY docker/render/start.sh /usr/local/bin/start.sh
RUN sed -i 's/\r$//' /usr/local/bin/start.sh \
 && chmod +x /usr/local/bin/start.sh \
 && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 10000
CMD ["start.sh"]
