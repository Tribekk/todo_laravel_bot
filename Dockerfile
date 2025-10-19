# syntax=docker/dockerfile:1.7

FROM php:8.3-fpm AS php-base

RUN apt-get update \
    && apt-get install -y git unzip default-mysql-client libzip-dev libicu-dev libpng-dev \
    && docker-php-ext-install pdo_mysql intl zip bcmath pcntl \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

FROM php-base AS php-deps
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress --no-scripts

FROM php-base AS frontend-build
RUN apt-get update \
    && apt-get install -y curl gnupg \
    && curl -fsSL https://deb.nodesource.com/setup_20.x | bash - \
    && apt-get install -y nodejs \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

COPY --from=php-deps /var/www/html/vendor ./vendor
COPY package.json package-lock.json ./
RUN npm ci

COPY . .

RUN composer run-script post-autoload-dump

RUN php artisan wayfinder:generate --with-form \
    && npm run build

FROM php-base AS app
WORKDIR /var/www/html

COPY --from=php-deps /var/www/html/vendor ./vendor
COPY . .
COPY --from=frontend-build /var/www/html/public/build ./public/build
COPY docker/entrypoint.sh /entrypoint.sh

RUN chmod +x /entrypoint.sh \
    && mkdir -p /opt/app \
    && cp -a /var/www/html/. /opt/app \
    && chown -R www-data:www-data /opt/app

ENTRYPOINT ["/entrypoint.sh"]
