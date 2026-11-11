# syntax=docker/dockerfile:1
#
# Sistema RSU (Laravel 12) - imágenes de la aplicación.
# Un solo Dockerfile con etapas («multi-stage») que produce dos imágenes:
#
#   docker build --target app -t alonsoluque/rsu-app:1.0 .   -> PHP-FPM + Laravel
#   docker build --target web -t alonsoluque/rsu-web:1.0 .   -> Nginx + archivos estáticos

# ---------------------------------------------------------------------------
# Etapa «base»: PHP 8.4 con las extensiones que exige la aplicación
# ---------------------------------------------------------------------------
FROM php:8.4-fpm-alpine AS base

RUN set -eux; \
    apk add --no-cache libzip libpng libjpeg-turbo freetype; \
    apk add --no-cache --virtual .build-deps $PHPIZE_DEPS libzip-dev libpng-dev libjpeg-turbo-dev freetype-dev; \
    docker-php-ext-configure gd --with-freetype --with-jpeg; \
    docker-php-ext-install -j"$(nproc)" gd pdo_mysql zip opcache; \
    apk del .build-deps

# Composer, tomado de su imagen oficial
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/html

# ---------------------------------------------------------------------------
# Etapa «vendor»: dependencias de PHP (sin las de desarrollo)
# ---------------------------------------------------------------------------
FROM base AS vendor

COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-progress --no-scripts --no-autoloader

# ---------------------------------------------------------------------------
# Etapa «assets»: compila CSS y JS con Vite (solo se usa para generar public/build)
# ---------------------------------------------------------------------------
FROM node:22-alpine AS assets

WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci

COPY vite.config.js tailwind.config.js postcss.config.js ./
COPY resources ./resources
# Tailwind revisa tambien las vistas de Jetstream y de la paginación para saber qué clases generar
COPY --from=vendor /var/www/html/vendor/laravel/jetstream ./vendor/laravel/jetstream
COPY --from=vendor /var/www/html/vendor/laravel/framework/src/Illuminate/Pagination/resources ./vendor/laravel/framework/src/Illuminate/Pagination/resources
RUN npm run build

# ---------------------------------------------------------------------------
# Etapa «app»: imagen final de la aplicación (PHP-FPM + código + dependencias)
# ---------------------------------------------------------------------------
FROM vendor AS app

COPY . .
COPY --from=assets /build/public/build ./public/build
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-rsu.ini
COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint.sh

RUN set -eux; \
    composer dump-autoload --optimize --no-dev; \
    rm -f /usr/local/bin/composer; \
    chmod +x /usr/local/bin/entrypoint.sh; \
    mkdir -p storage/app/public storage/app/private storage/framework/cache/data \
             storage/framework/sessions storage/framework/views storage/logs bootstrap/cache; \
    chown -R www-data:www-data storage bootstrap/cache

# El proceso corre sin privilegios de administrador
USER www-data

EXPOSE 9000
ENTRYPOINT ["entrypoint.sh"]
CMD ["php-fpm"]

# ---------------------------------------------------------------------------
# Etapa «web»: Nginx con la configuración del sitio y los archivos públicos
# ---------------------------------------------------------------------------
FROM nginx:1.27-alpine AS web

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=app /var/www/html/public /var/www/html/public

EXPOSE 80
