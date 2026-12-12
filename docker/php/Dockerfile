# PHP-FPM pour l'API Laravel 11
FROM php:8.3-fpm-alpine

ARG UID=1000
ARG GID=1000

# Dépendances système + extensions : PostgreSQL, Redis, intl, zip, bcmath, gd, pcntl (Horizon)
# sodium (signature Ed25519 des billets) est déjà inclus dans l'image officielle.
RUN apk add --no-cache icu-libs libzip libpng libjpeg-turbo freetype postgresql-libs \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev libzip-dev libpng-dev \
       libjpeg-turbo-dev freetype-dev postgresql-dev linux-headers \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql intl zip bcmath gd pcntl opcache \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps \
    && php -m | grep -qi sodium

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-event.ini

# Utilisateur non-root aligné sur l'hôte pour les fichiers montés
RUN addgroup -g ${GID} app && adduser -D -u ${UID} -G app app \
    && sed -i 's/^user = www-data/user = app/; s/^group = www-data/group = app/' /usr/local/etc/php-fpm.d/www.conf

USER app
WORKDIR /var/www/backend

EXPOSE 9000
CMD ["php-fpm"]
