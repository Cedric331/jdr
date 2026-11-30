# syntax=docker/dockerfile:1

###############################################################################
# Base : PHP 8.4 + extensions communes a tous les environnements
###############################################################################
FROM php:8.4-fpm-alpine AS base

COPY --from=mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/

# pcntl et sockets ne sont pas optionnels ici : le premier fait tourner
# queue:work proprement, le second fait tourner Reverb.
RUN install-php-extensions \
        bcmath \
        exif \
        gd \
        intl \
        opcache \
        pcntl \
        pdo_mysql \
        redis \
        sockets \
        zip \
    && apk add --no-cache git mysql-client

WORKDIR /var/www/html

###############################################################################
# Dev : composer, utilisateur non-root aligne sur l'UID hote
###############################################################################
FROM base AS dev

ARG UID=1000
ARG GID=1000

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN apk add --no-cache shadow nodejs npm \
    && addgroup -g ${GID} app \
    && adduser -u ${UID} -G app -h /home/app -s /bin/sh -D app \
    && mkdir -p /var/www/html /home/app/.composer /home/app/.npm \
    && chown -R app:app /var/www/html /home/app

COPY docker/php/php.dev.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/www.conf    /usr/local/etc/php-fpm.d/zz-app.conf

USER app

###############################################################################
# Build : vendor de prod + assets compiles
###############################################################################
FROM base AS build

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
RUN apk add --no-cache nodejs npm

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY package.json package-lock.json ./
RUN npm ci

COPY . .
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev \
    && npm run build \
    && rm -rf node_modules

###############################################################################
# Prod : runtime seul, sans composer, sans node, sans sources front
###############################################################################
FROM base AS prod

ENV APP_ENV=production \
    APP_DEBUG=false

COPY docker/php/php.prod.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/www.conf     /usr/local/etc/php-fpm.d/zz-app.conf

COPY --from=build --chown=www-data:www-data /var/www/html /var/www/html

RUN chmod -R ug+rwx storage bootstrap/cache

USER www-data

EXPOSE 9000
CMD ["php-fpm"]
