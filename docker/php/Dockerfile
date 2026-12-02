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

# Les variables VITE_ sont FIGEES dans le bundle au moment du build : Vite les
# remplace par leur valeur litterale, elles ne sont pas lues a l'execution.
# Et `.dockerignore` exclut `.env`, a juste titre. Sans ces arguments, la cle
# de Reverb vaut `undefined` dans le JavaScript, `window.Echo` n'est jamais
# cree, et le jeu tourne SANS temps reel : pas de narration en direct, pas de
# des, pas de statut de tour. Rien n'echoue, rien ne s'affiche en console.
# C'est la panne la plus couteuse a diagnostiquer de tout le deploiement.
ARG VITE_APP_NAME="JDR"
ARG VITE_REVERB_APP_KEY
ARG VITE_REVERB_HOST
ARG VITE_REVERB_PORT=443
ARG VITE_REVERB_SCHEME=https

ENV VITE_APP_NAME=${VITE_APP_NAME} \
    VITE_REVERB_APP_KEY=${VITE_REVERB_APP_KEY} \
    VITE_REVERB_HOST=${VITE_REVERB_HOST} \
    VITE_REVERB_PORT=${VITE_REVERB_PORT} \
    VITE_REVERB_SCHEME=${VITE_REVERB_SCHEME}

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

###############################################################################
# Web : nginx qui porte les assets compiles
#
# Les fichiers statiques sont CUITS dans l'image du serveur web plutot que
# partages par un volume. Un volume nomme monte sur un repertoire deja peuple
# n'est initialise qu'a sa creation : apres une reconstruction, il servirait
# en silence les assets de la version precedente, et le navigateur melangerait
# deux versions du meme site. Ici, reconstruire l'image reconstruit les assets.
#
# nginx a besoin de `public/index.php` en local pour resoudre `$realpath_root` ;
# c'est php-fpm, dans l'autre conteneur, qui l'execute.
###############################################################################
FROM nginx:1.29-alpine AS web

# En TEMPLATE et non en conf.d : l'entree de l'image nginx y remplace les
# variables d'environnement au demarrage, ce qui permet de changer de nom de
# domaine sans reconstruire. Le filtre JDR_ evite qu'envsubst ne devore les
# variables de nginx lui-meme ($host, $uri).
COPY docker/nginx/prod.conf /etc/nginx/templates/default.conf.template
ENV NGINX_ENVSUBST_FILTER=JDR_
COPY --from=build /var/www/html/public /var/www/html/public

# Le lien public/storage doit exister DANS cette image : .dockerignore
# l'exclut du contexte a juste titre, et le volume de stockage est monte a
# cote, sur /var/www/html/storage. Sans ce lien, `location /storage/`
# rendrait 404 le jour ou le module images s'allume, en silence.
RUN ln -s ../storage/app/public /var/www/html/public/storage
