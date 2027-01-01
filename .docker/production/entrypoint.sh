#!/bin/bash
# prepare application and start services (web server + monitoring process)
set -euo pipefail

cd /var/www

# run app console command as web user
console() {
    setpriv --reuid=www-data --regid=www-data --init-groups php bin/console --no-interaction "$@"
}

# check if database server responds (open port is not enough, docker opens published ports before the database is ready)
database_responds() {
    DB_HOST="$DB_HOST" DB_PORT="$DB_PORT" php -r '
        try {
            new PDO(
                "mysql:host=" . getenv("DB_HOST") . ";port=" . getenv("DB_PORT"),
                getenv("DATABASE_USERNAME") ?: "root",
                getenv("DATABASE_PASSWORD") ?: "root",
                [PDO::ATTR_TIMEOUT => 3]
            );
        } catch (PDOException $e) {
            // connection errors: unable to connect, server gone away, connection lost
            exit(in_array($e->getCode(), [2002, 2006, 2013]) ? 1 : 0);
        }
    ' 2>/dev/null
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

# check if host is accessible (host mode executes system commands on the docker host)
if [ "${HOST_MODE:-false}" = "true" ]; then
    if [ "$(readlink /proc/1/ns/mnt)" = "$(readlink /proc/self/ns/mnt)" ] || ! admin-suite-host true; then
        echo '[entrypoint] HOST_MODE requires "pid: host" and "privileged: true" in docker-compose.yml' >&2
        exit 1
    fi
    echo "[entrypoint] host mode enabled, system commands are executed on host: $(admin-suite-host uname -n)"
fi

# configure web server address (all addresses are used when WEB_HOST is not set)
echo "Listen ${WEB_HOST:+$WEB_HOST:}$WEB_PORT" > /etc/apache2/ports.conf

# create missing suite configs in the config directory (existing files are never changed)
mkdir -p "$SUITE_CONFIG_DIR"
for default_config in config/suite/*.json; do
    config_name=$(basename "$default_config")
    config_path="$SUITE_CONFIG_DIR/$config_name"
    if [ -e "$config_path" ]; then
        continue
    fi

    # prefer custom config mounted to the app root directory
    if [ -f "$config_name" ]; then
        default_config="$config_name"
    fi
    if cp "$default_config" "$config_path"; then
        chown --reference="$SUITE_CONFIG_DIR" "$config_path"
        chmod 644 "$config_path"
        echo "[entrypoint] created config: $config_path"
    else
        echo "[entrypoint] config $config_path cannot be created, default values will be used" >&2
    fi
done

# warn about configs that are not readable by the web user
for config_path in "$SUITE_CONFIG_DIR"/*.json; do
    if [ -e "$config_path" ] && ! setpriv --reuid=www-data --regid=www-data --init-groups test -r "$config_path"; then
        echo "[entrypoint] config $config_path is not readable by the web user, fix its permissions" >&2
    fi
done

# wait for database server
DB_HOST="${DATABASE_HOST:-127.0.0.1}"
DB_PORT="${DATABASE_PORT:-3306}"
attempt=1
until database_responds; do
    if [ "$attempt" -ge 60 ]; then
        echo "[entrypoint] database server $DB_HOST:$DB_PORT is not available" >&2
        exit 1
    fi
    echo "[entrypoint] waiting for database server $DB_HOST:$DB_PORT ($attempt/60)"
    attempt=$((attempt + 1))
    sleep 2
done

# create database (if not exists)
if ! console doctrine:database:create --if-not-exists; then
    echo "[entrypoint] database ${DATABASE_NAME:-admin_suite} cannot be created, check DATABASE_* variables and privileges of the database user" >&2
    exit 1
fi

# migrate database to latest version
console doctrine:migrations:migrate --allow-no-migration

# create default owner account (optional, only if no user exists)
console app:user:create:default
unset ADMIN_USERNAME ADMIN_PASSWORD

echo "[entrypoint] starting services"
exec "$@"
