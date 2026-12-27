#!/bin/sh
# Builds and starts Malka Mail, then creates the administrator.
set -e
cd "$(dirname "$0")"

[ -f .env ] || cp .env.example .env

# Fills an empty variable in .env with a generated value.
fill() {
    if grep -q "^$1=$" .env; then
        sed -i.bak "s|^$1=$|$1=$2|" .env && rm -f .env.bak
    fi
}

fill APP_KEY "base64:$(openssl rand -base64 32)"
fill DB_PASSWORD "$(openssl rand -hex 24)"

docker compose build
docker compose run --rm app php artisan malka:install
docker compose up -d
