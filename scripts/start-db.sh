#!/usr/bin/env bash
# Запуск локального экземпляра MariaDB для учебного проекта (без root).
# Данные хранятся в ~/.local/share/tosha-mysql (можно переопределить BOOKSTORE_DB_BASE).
set -euo pipefail

BASE="${BOOKSTORE_DB_BASE:-$HOME/.local/share/tosha-mysql}"
SOCK="$BASE/run/mysqld.sock"
PORT="${BOOKSTORE_DB_PORT:-3307}"

if mariadb --no-defaults --socket="$SOCK" -uroot -e "SELECT 1" >/dev/null 2>&1; then
    echo "MariaDB уже запущен (socket: $SOCK, порт: $PORT)"
    exit 0
fi

mkdir -p "$BASE/data" "$BASE/run"

if [ ! -d "$BASE/data/mysql" ]; then
    echo "Инициализация каталога данных MariaDB в $BASE/data ..."
    mariadb-install-db --no-defaults \
        --datadir="$BASE/data" \
        --auth-root-authentication-method=normal \
        --skip-test-db >"$BASE/init.log" 2>&1
fi

nohup mariadbd --no-defaults \
    --datadir="$BASE/data" \
    --socket="$SOCK" \
    --pid-file="$BASE/run/mysqld.pid" \
    --port="$PORT" \
    --bind-address=127.0.0.1 \
    --log-error="$BASE/error.log" >/dev/null 2>&1 &

for _ in $(seq 1 40); do
    if mariadb --no-defaults --socket="$SOCK" -uroot -e "SELECT 1" >/dev/null 2>&1; then
        break
    fi
    sleep 0.5
done

if ! mariadb --no-defaults --socket="$SOCK" -uroot -e "SELECT 1" >/dev/null 2>&1; then
    echo "Не удалось запустить MariaDB. Смотрите лог: $BASE/error.log" >&2
    exit 1
fi

mariadb --no-defaults --socket="$SOCK" -uroot <<'SQL'
CREATE DATABASE IF NOT EXISTS bookstore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS bookstore_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'bookstore'@'127.0.0.1' IDENTIFIED BY 'bookstore';
CREATE USER IF NOT EXISTS 'bookstore'@'localhost' IDENTIFIED BY 'bookstore';
GRANT ALL PRIVILEGES ON bookstore.* TO 'bookstore'@'127.0.0.1';
GRANT ALL PRIVILEGES ON bookstore_test.* TO 'bookstore'@'127.0.0.1';
GRANT ALL PRIVILEGES ON bookstore.* TO 'bookstore'@'localhost';
GRANT ALL PRIVILEGES ON bookstore_test.* TO 'bookstore'@'localhost';
FLUSH PRIVILEGES;
SQL

echo "MariaDB запущен: 127.0.0.1:$PORT (БД: bookstore, bookstore_test; пользователь: bookstore / bookstore)"
