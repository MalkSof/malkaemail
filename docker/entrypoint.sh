#!/bin/sh
set -e

case "$1" in
    web)
        php artisan optimize
        exec frankenphp run --config /etc/frankenphp/Caddyfile
        ;;
    worker)
        exec php artisan horizon
        ;;
    scheduler)
        exec php artisan schedule:work
        ;;
    *)
        exec "$@"
        ;;
esac
