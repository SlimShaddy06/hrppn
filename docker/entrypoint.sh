#!/bin/sh
set -e

cd /var/www/html

mkdir -p \
    storage/app/private \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache

if [ "${DB_CONNECTION:-pgsql}" = "pgsql" ] && [ -n "${DB_HOST:-}" ]; then
    echo "Waiting for PostgreSQL at ${DB_HOST}:${DB_PORT:-5432}..."
    tries=0
    until nc -z "${DB_HOST}" "${DB_PORT:-5432}" >/dev/null 2>&1; do
        tries=$((tries + 1))
        if [ "$tries" -ge 30 ]; then
            echo "PostgreSQL connection timeout." >&2
            exit 1
        fi
        sleep 1
    done
fi

if [ "${DB_CONNECTION:-pgsql}" = "sqlite" ] && [ -n "${DB_DATABASE:-}" ]; then
    mkdir -p "$(dirname "${DB_DATABASE}")"
    touch "${DB_DATABASE}"
    chown -R www-data:www-data "$(dirname "${DB_DATABASE}")"
fi

APP_LISTEN_PORT="${PORT:-8080}"
sed -i "s/listen [0-9]* default_server;/listen ${APP_LISTEN_PORT} default_server;/g" /etc/nginx/http.d/default.conf

if [ ! -L public/storage ]; then
    php artisan storage:link --force >/dev/null 2>&1 || true
fi

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php artisan migrate --force --no-interaction
fi

if [ "${AUTO_SEED_EMPTY:-true}" = "true" ]; then
    needs_seed=$(php -r '
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $missing = ! \App\Models\Employee::query()->exists()
            || ! \App\Models\LetterTemplate::query()->exists();
        echo $missing ? "1" : "0";
    ' 2>/dev/null || echo "0")

    if [ "$needs_seed" = "1" ]; then
        echo "Incomplete or empty HR data detected. Running db:seed..."
        php artisan db:seed --force --no-interaction
    fi
fi

php artisan config:cache --no-interaction

if [ ! -f bootstrap/cache/routes-v7.php ]; then
    php artisan route:cache --no-interaction
fi

chown -R www-data:www-data storage bootstrap/cache

php-fpm -D
exec nginx -g "daemon off;"
