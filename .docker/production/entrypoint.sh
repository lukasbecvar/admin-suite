#!/bin/bash
# prepare application and start services (web server + monitoring process)
set -euo pipefail

cd /var/www

# run app console command as web user
console() {
    setpriv --reuid=www-data --regid=www-data --init-groups php bin/console --no-interaction "$@"
}

# check required secret
if [ -z "${APP_SECRET:-}" ]; then
    echo "[entrypoint] APP_SECRET is not set, generate one with: openssl rand -hex 16" >&2
    exit 1
fi

# generate random anti log token if not configured
if [ -z "${ANTI_LOG_TOKEN:-}" ]; then
    ANTI_LOG_TOKEN=$(php -r 'echo bin2hex(random_bytes(16));')
    export ANTI_LOG_TOKEN
fi

# wait for database server
DB_HOST="${DATABASE_HOST:-127.0.0.1}"
DB_PORT="${DATABASE_PORT:-3306}"
attempt=1
until timeout 3 bash -c "exec 3<>/dev/tcp/$DB_HOST/$DB_PORT" 2>/dev/null; do
    if [ "$attempt" -ge 60 ]; then
        echo "[entrypoint] database server $DB_HOST:$DB_PORT is not available" >&2
        exit 1
    fi
    echo "[entrypoint] waiting for database server $DB_HOST:$DB_PORT ($attempt/60)"
    attempt=$((attempt + 1))
    sleep 2
done

# create database (if not exists)
console doctrine:database:create --if-not-exists

# migrate database to latest version
console doctrine:migrations:migrate --allow-no-migration

echo "[entrypoint] starting services"
exec "$@"
