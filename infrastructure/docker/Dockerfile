# syntax=docker/dockerfile:1.7
# Production images for HRFlow Career Connect (linux/amd64 and linux/arm64).
#   target "app": PHP-FPM with Drupal code (web pods, queue workers, CronJobs, deploy Job)
#   target "web": nginx serving static assets and proxying PHP to the app container
# Build from the repository root:
#   docker build -f infrastructure/docker/Dockerfile --target app -t hrflow-app .
#   docker build -f infrastructure/docker/Dockerfile --target web -t hrflow-web .

ARG PHP_VERSION=8.3

FROM composer:2.8 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --prefer-dist --ignore-platform-reqs
COPY web/modules/custom web/modules/custom
COPY web/themes/custom web/themes/custom
COPY web/sites web/sites
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader --ignore-platform-reqs

FROM node:22-alpine AS theme
WORKDIR /theme
COPY web/themes/custom/hrflow_uswds/package.json web/themes/custom/hrflow_uswds/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY web/themes/custom/hrflow_uswds/ ./
RUN npm run build

FROM php:${PHP_VERSION}-fpm-alpine AS app
RUN apk add --no-cache icu-libs libpng libjpeg-turbo libwebp freetype libzip mysql-client \
 && apk add --no-cache --virtual .build $PHPIZE_DEPS icu-dev libpng-dev libjpeg-turbo-dev libwebp-dev freetype-dev libzip-dev linux-headers \
 && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
 && docker-php-ext-install -j"$(nproc)" gd intl opcache pdo_mysql zip bcmath \
 && pecl install redis apcu && docker-php-ext-enable redis apcu \
 && apk del .build && rm -rf /tmp/pear
COPY infrastructure/docker/php.ini /usr/local/etc/php/conf.d/zz-hrflow.ini
COPY infrastructure/docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-hrflow.conf
WORKDIR /var/www/html
COPY --from=vendor --chown=root:root /app/vendor vendor
COPY --from=vendor --chown=root:root /app/web web
COPY --chown=root:root composer.json composer.lock ./
COPY --chown=root:root config config
COPY --chown=root:root data data
COPY --from=theme --chown=root:root /theme/dist web/themes/custom/hrflow_uswds/dist
# Code is read-only for the runtime user; writable paths are mounted volumes (EFS).
RUN mkdir -p web/sites/default/files private /tmp/drupal && chown -R www-data:www-data web/sites/default/files private /tmp/drupal
ENV PATH="/var/www/html/vendor/bin:${PATH}" HRFLOW_ENV=production HRFLOW_TMP_PATH=/tmp/drupal
USER www-data
EXPOSE 9000
HEALTHCHECK --interval=30s --timeout=5s CMD php -r 'exit(@fsockopen("127.0.0.1", 9000) ? 0 : 1);'
CMD ["php-fpm", "-F"]

FROM nginxinc/nginx-unprivileged:1.27-alpine AS web
COPY infrastructure/docker/nginx.conf /etc/nginx/conf.d/default.conf
USER root
COPY --from=app /var/www/html/web /var/www/html/web
RUN find /var/www/html/web -name '*.php' -delete
USER nginx
EXPOSE 8080
