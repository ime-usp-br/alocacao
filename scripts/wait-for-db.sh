#!/usr/bin/env bash
# Aguarda o banco externo por dominio, com retry e timeout.
set -euo pipefail

SCRIPT_DIR="$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)"
# shellcheck source=scripts/lib/db-env.sh
. "$SCRIPT_DIR/lib/db-env.sh"

resolve_db_env

DB_WAIT_TIMEOUT="${DB_WAIT_TIMEOUT:-60}"
DB_WAIT_INTERVAL="${DB_WAIT_INTERVAL:-2}"
KIND="$(db_connection_kind)"

if [ "$KIND" = "sqlite" ]; then
    echo "[wait-for-db] DB_CONNECTION=sqlite; nenhuma espera necessaria."
    exit 0
fi

[ "$KIND" != "unsupported" ] || db_fail "DB_CONNECTION nao suportado: ${DB_CONNECTION:-<vazio>}"

db_require DB_HOST
db_require DB_PORT
db_require DB_DATABASE
db_require DB_USERNAME
db_validate_host

export DB_HOST DB_PORT DB_DATABASE DB_USERNAME

probe_db() {
    case "$KIND" in
        mysql)
            export DB_WAIT_DSN="mysql:host=${DB_HOST};port=${DB_PORT};dbname=${DB_DATABASE};charset=utf8mb4"
            if command -v php >/dev/null 2>&1; then
                DB_PASSWORD="${DB_PASSWORD:-}" php -r '
                    try {
                        $pdo = new PDO(
                            getenv("DB_WAIT_DSN"),
                            getenv("DB_USERNAME"),
                            getenv("DB_PASSWORD"),
                            [PDO::ATTR_TIMEOUT => 3, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
                        );
                        $pdo->query("SELECT 1");
                    } catch (Throwable $e) {
                        exit(1);
                    }
                ' >/dev/null 2>&1
            elif command -v mysql >/dev/null 2>&1; then
                MYSQL_PWD="${DB_PASSWORD:-}" mysql \
                    --connect-timeout=3 \
                    --host="$DB_HOST" \
                    --port="$DB_PORT" \
                    --user="$DB_USERNAME" \
                    --execute='SELECT 1' \
                    "$DB_DATABASE" >/dev/null 2>&1
            else
                echo "[wait-for-db] cliente MySQL indisponivel" >&2
                return 1
            fi
            ;;
        pgsql)
            export DB_WAIT_DSN="pgsql:host=${DB_HOST};port=${DB_PORT};dbname=${DB_DATABASE}"
            if command -v php >/dev/null 2>&1; then
                DB_PASSWORD="${DB_PASSWORD:-}" php -r '
                    try {
                        $pdo = new PDO(
                            getenv("DB_WAIT_DSN"),
                            getenv("DB_USERNAME"),
                            getenv("DB_PASSWORD"),
                            [PDO::ATTR_TIMEOUT => 3, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
                        );
                        $pdo->query("SELECT 1");
                    } catch (Throwable $e) {
                        exit(1);
                    }
                ' >/dev/null 2>&1
            elif command -v pg_isready >/dev/null 2>&1; then
                PGPASSWORD="${DB_PASSWORD:-}" pg_isready \
                    --host="$DB_HOST" \
                    --port="$DB_PORT" \
                    --dbname="$DB_DATABASE" \
                    --username="$DB_USERNAME" >/dev/null 2>&1
            else
                echo "[wait-for-db] cliente PostgreSQL indisponivel" >&2
                return 1
            fi
            ;;
    esac
}

echo "[wait-for-db] Aguardando ${DB_CONNECTION} em ${DB_HOST}:${DB_PORT}/${DB_DATABASE} (timeout ${DB_WAIT_TIMEOUT}s)..."

deadline="$(( $(date +%s) + DB_WAIT_TIMEOUT ))"
while :; do
    if probe_db; then
        echo "[wait-for-db] Banco externo disponivel."
        exit 0
    fi

    if [ "$(date +%s)" -ge "$deadline" ]; then
        printf '[wait-for-db] ERRO: banco externo inacessivel apos %ss (%s:%s/%s).\n' \
            "$DB_WAIT_TIMEOUT" "$DB_HOST" "$DB_PORT" "$DB_DATABASE" >&2
        printf '[wait-for-db] Verifique DNS, firewall e credenciais fornecidas pela infraestrutura.\n' >&2
        exit 1
    fi

    sleep "$DB_WAIT_INTERVAL"
done
