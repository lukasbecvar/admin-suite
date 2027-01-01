# production image: web server + monitoring process (database is not included)

# install backend dependencies
FROM composer:2 AS backend
WORKDIR /app
COPY composer.json symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --ignore-platform-reqs --no-interaction --no-progress
COPY . .
RUN composer dump-autoload --no-dev --no-scripts --classmap-authoritative --ignore-platform-reqs

# build frontend assets
FROM node:24-slim AS frontend
WORKDIR /app
COPY package.json ./
RUN npm install --loglevel=error --no-fund --no-audit
COPY webpack.config.mjs ./
COPY assets ./assets
COPY view ./view
RUN npm run build

# final image
FROM php:8.5-apache
WORKDIR /var/www

# install system packages and php extensions
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libfreetype6-dev libjpeg62-turbo-dev libicu-dev libgmp-dev libpng-dev libzip-dev \
        iputils-ping supervisor procps unzip curl file sudo \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql intl gmp gd zip \
    && rm -rf /var/lib/apt/lists/*

# allow web user to execute sudo commands (required by file system browser, terminal, etc.)
RUN echo 'www-data ALL=(ALL) NOPASSWD: ALL' > /etc/sudoers.d/www-data && chmod 0440 /etc/sudoers.d/www-data

# print apache logs to container output
RUN rm -f /var/log/apache2/*.log \
    && a2disconf other-vhosts-access-log \
    && sed -i 's#^ErrorLog .*#ErrorLog /proc/self/fd/2#' /etc/apache2/apache2.conf

# service configs
COPY .docker/production/php.ini /usr/local/etc/php/php.ini
COPY .docker/production/supervisord.conf /etc/supervisor/supervisord.conf
COPY .docker/production/apache-site.conf /etc/apache2/sites-available/000-default.conf
COPY --chmod=755 .docker/production/entrypoint.sh /usr/local/bin/admin-suite-entrypoint
COPY --chmod=755 .docker/production/host-exec.sh /usr/local/bin/admin-suite-host

# application files
RUN rm -rf /var/www/html && chown www-data:www-data /var/www
COPY --from=backend --chown=www-data:www-data /app ./
COPY --from=frontend --chown=www-data:www-data /app/public/assets ./public/assets
COPY --chown=www-data:www-data .docker/production/services-monitoring.json ./config/suite/services-monitoring.json

ENV APP_ENV=prod TZ=UTC WEB_PORT=80 SUITE_CONFIG_DIR=/config HOST_MODE=false

# create default env config (without secrets, all values can be overridden by container environment)
# and warm up application cache
USER www-data
RUN echo 'APP_ENV=prod' > .env \
    && grep -vE '^(APP_SECRET|ANTI_LOG_TOKEN)=' .env.dev > .env.prod \
    && sed -i 's/^NETWORK_INTERFACE=.*/NETWORK_INTERFACE=auto/' .env.prod \
    && rm -rf .env.dev .docker \
    && mkdir -p var/sessions/prod var/log \
    && php bin/console cache:warmup --no-interaction \
    && php bin/console assets:install public --no-interaction
USER root

EXPOSE 80
STOPSIGNAL SIGTERM
HEALTHCHECK --interval=30s --timeout=5s --start-period=120s CMD curl -fsS -o /dev/null "http://${WEB_HOST:-127.0.0.1}:${WEB_PORT}/robots.txt"

ENTRYPOINT ["admin-suite-entrypoint"]
CMD ["supervisord", "-c", "/etc/supervisor/supervisord.conf"]
