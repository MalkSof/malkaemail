FROM dunglas/frankenphp:1-php8.5-trixie AS base

RUN install-php-extensions pdo_pgsql redis pcntl intl gd exif zip bcmath opcache \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf 'expose_php = Off\nupload_max_filesize = 20M\npost_max_size = 25M\nmemory_limit = 256M\n' > "$PHP_INI_DIR/conf.d/malka.ini"

WORKDIR /app

FROM base AS build

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=node:24-trixie-slim /usr/local/ /usr/local/node/
ENV PATH="/usr/local/node/bin:${PATH}"

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

COPY package.json package-lock.json .npmrc ./
RUN npm ci

# Wayfinder runs artisan while building the assets.
COPY . .
RUN composer dump-autoload --optimize --no-dev \
    && npm run build \
    && rm -rf node_modules

FROM base

COPY docker/Caddyfile /etc/frankenphp/Caddyfile
COPY docker/entrypoint.sh /usr/local/bin/malka
COPY --from=build --chown=www-data:www-data /app /app
# Compiles the emails.
COPY --from=build /usr/local/node/bin/node /usr/local/bin/node

RUN chmod +x /usr/local/bin/malka \
    && mkdir -p /data/caddy /config/caddy \
    && chown -R www-data:www-data /data /config

USER www-data

# The check of the base image needs the Caddy admin port, which is disabled.
HEALTHCHECK NONE

ENTRYPOINT ["malka"]
CMD ["web"]
