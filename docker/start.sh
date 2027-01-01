#!/bin/sh
set -eu

port="${PORT:-10000}"
embedded_db="${EMBEDDED_DB:-}"
db_pid=""

if [ -z "$embedded_db" ]; then
    if [ -n "${DB_HOST:-}${DB_DATABASE:-}${DB_USERNAME:-}${DB_PASSWORD:-}" ]; then
        embedded_db="0"
    else
        embedded_db="1"
    fi
fi

if [ "$embedded_db" = "1" ]; then
    db_dir="/var/lib/mysql"
    db_socket="/run/mysqld/mysqld.sock"
    db_password_file="${db_dir}/.inventory_db_password"

    mkdir -p /run/mysqld "${db_dir}"
    chown -R mysql:mysql /run/mysqld "${db_dir}"

    if [ ! -d "${db_dir}/mysql" ]; then
        mariadb-install-db --user=mysql --datadir="${db_dir}" --skip-test-db >/dev/null
    fi

    if [ -f "${db_password_file}" ]; then
        db_password="$(cat "${db_password_file}")"
    else
        db_password="$(od -An -N24 -tx1 /dev/urandom | tr -d ' \n')"
        printf '%s' "${db_password}" > "${db_password_file}"
        chmod 600 "${db_password_file}"
    fi

    mariadbd \
        --user=mysql \
        --datadir="${db_dir}" \
        --bind-address=127.0.0.1 \
        --port=3306 \
        --socket="${db_socket}" \
        --pid-file=/run/mysqld/mysqld.pid &
    db_pid=$!
    attempts=0
    until mariadb-admin --socket="${db_socket}" ping --silent >/dev/null 2>&1; do
        attempts=$((attempts + 1))
        if [ "${attempts}" -ge 60 ]; then
            echo 'MariaDB did not become ready.' >&2
            exit 1
        fi
        sleep 1
    done

    export DB_HOST=127.0.0.1
    export DB_PORT=3306
    export DB_DATABASE=inventory_management
    export DB_USERNAME=inventory_app
    export DB_PASSWORD="${db_password}"
    export DB_CHARSET=utf8mb4

    if [ ! -f "${db_dir}/.inventory_schema_ready" ]; then
        mariadb --socket="${db_socket}" -uroot < /var/www/html/database/schema.sql
        mariadb --socket="${db_socket}" -uroot -e "CREATE USER IF NOT EXISTS 'inventory_app'@'127.0.0.1' IDENTIFIED BY '${db_password}'; CREATE USER IF NOT EXISTS 'inventory_app'@'localhost' IDENTIFIED BY '${db_password}'; ALTER USER 'inventory_app'@'127.0.0.1' IDENTIFIED BY '${db_password}'; ALTER USER 'inventory_app'@'localhost' IDENTIFIED BY '${db_password}'; GRANT ALL PRIVILEGES ON inventory_management.* TO 'inventory_app'@'127.0.0.1', 'inventory_app'@'localhost'; FLUSH PRIVILEGES;"
        touch "${db_dir}/.inventory_schema_ready"
    fi

elif [ "$embedded_db" = "0" ]; then
    : "${DB_HOST:?DB_HOST is required when EMBEDDED_DB=0.}"
    : "${DB_DATABASE:?DB_DATABASE is required when EMBEDDED_DB=0.}"
    : "${DB_USERNAME:?DB_USERNAME is required when EMBEDDED_DB=0.}"
    : "${DB_PASSWORD:?DB_PASSWORD is required when EMBEDDED_DB=0.}"
    export DB_PORT="${DB_PORT:-3306}"
    export DB_CHARSET="${DB_CHARSET:-utf8mb4}"
else
    echo 'EMBEDDED_DB must be either 0 or 1.' >&2
    exit 1
fi

if [ -n "${INITIAL_ADMIN_PASSWORD:-}" ]; then
    php /var/www/html/bin/seed_demo.php
    php /var/www/html/bin/runtime_check.php
fi

sed -ri "s/^Listen [0-9]+$/Listen ${port}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${port}>/" /etc/apache2/sites-available/000-default.conf

apache2-foreground &
apache_pid=$!
trap 'kill "${apache_pid}" 2>/dev/null || true; if [ -n "${db_pid}" ]; then kill "${db_pid}" 2>/dev/null || true; fi' EXIT INT TERM

if [ -n "${INITIAL_ADMIN_PASSWORD:-}" ]; then
    sleep 1
    attempts=0
    until php /var/www/html/bin/http_smoke.php; do
        attempts=$((attempts + 1))
        if [ "${attempts}" -ge 20 ]; then
            echo 'HTTP smoke check did not pass.' >&2
            exit 1
        fi
        sleep 1
    done
fi

wait "${apache_pid}"
