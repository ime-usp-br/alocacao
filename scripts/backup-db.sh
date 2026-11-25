#!/usr/bin/env bash
# Backup padronizado do banco externo do projeto.
# Funciona no host ou dentro do container, desde que o cliente do banco exista.
set -euo pipefail

SCRIPT_DIR="$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)"
# shellcheck source=scripts/lib/db-env.sh
. "$SCRIPT_DIR/lib/db-env.sh"

resolve_db_env

PROJECT_NAME="${PROJECT_NAME:-alocacao}"
APP_ENV="${APP_ENV:-}"
BACKUP_DIR="${BACKUP_DIR:-backups}"
BACKUP_RETENTION_DAYS="${BACKUP_RETENTION_DAYS:-7}"
KIND="$(db_connection_kind)"

[ -n "$APP_ENV" ] || db_fail "APP_ENV obrigatorio"
[ "$KIND" != "sqlite" ] || db_fail "backup de SQLite nao e suportado por este script"
[ "$KIND" != "unsupported" ] || db_fail "DB_CONNECTION nao suportado: ${DB_CONNECTION:-<vazio>}"

db_require DB_HOST
db_require DB_PORT
db_require DB_DATABASE
db_require DB_USERNAME
db_validate_host

case "$BACKUP_RETENTION_DAYS" in
    ''|*[!0-9]*) db_fail "BACKUP_RETENTION_DAYS deve ser um inteiro >= 0" ;;
esac

mkdir -p "$BACKUP_DIR"
[ -w "$BACKUP_DIR" ] || db_fail "BACKUP_DIR sem permissao de escrita: $BACKUP_DIR"

umask 077

STAMP="$(date +%Y%m%d-%H%M%S)"
SAFE_DB="$(printf '%s' "$DB_DATABASE" | tr -c 'A-Za-z0-9._-' '_')"
BASENAME="${PROJECT_NAME}-${APP_ENV}-${SAFE_DB}-${STAMP}.sql.gz"
FINAL="${BACKUP_DIR}/${BASENAME}"
TMP_SQL="${BACKUP_DIR}/.${BASENAME}.tmp.sql"
TMP_GZ="${BACKUP_DIR}/.${BASENAME}.tmp.gz"

cleanup() {
    rm -f "$TMP_SQL" "$TMP_GZ"
}
trap cleanup EXIT HUP INT TERM

echo "[backup-db] Validando conexao com ${DB_CONNECTION} em ${DB_HOST}:${DB_PORT}/${DB_DATABASE}..."

case "$KIND" in
    mysql)
        MYSQL_PWD="${DB_PASSWORD:-}" mysql \
            --connect-timeout=10 \
            --host="$DB_HOST" \
            --port="$DB_PORT" \
            --user="$DB_USERNAME" \
            --execute='SELECT 1' \
            "$DB_DATABASE" >/dev/null

        echo "[backup-db] Gerando dump..."
        MYSQL_PWD="${DB_PASSWORD:-}" mysqldump \
            --host="$DB_HOST" \
            --port="$DB_PORT" \
            --user="$DB_USERNAME" \
            --single-transaction \
            --quick \
            --routines \
            --events \
            --triggers \
            "$DB_DATABASE" > "$TMP_SQL"
        ;;
    pgsql)
        PGPASSWORD="${DB_PASSWORD:-}" psql \
            --host="$DB_HOST" \
            --port="$DB_PORT" \
            --username="$DB_USERNAME" \
            --dbname="$DB_DATABASE" \
            --no-password \
            --command='SELECT 1' >/dev/null

        echo "[backup-db] Gerando dump..."
        PGPASSWORD="${DB_PASSWORD:-}" pg_dump \
            --host="$DB_HOST" \
            --port="$DB_PORT" \
            --username="$DB_USERNAME" \
            --no-password \
            --no-owner \
            --no-privileges \
            --format=plain \
            "$DB_DATABASE" > "$TMP_SQL"
        ;;
esac

gzip -9 -c "$TMP_SQL" > "$TMP_GZ"
mv "$TMP_GZ" "$FINAL"
( cd "$BACKUP_DIR" && sha256sum "$BASENAME" > "${BASENAME}.sha256" )

if [ "$BACKUP_RETENTION_DAYS" -gt 0 ]; then
    find "$BACKUP_DIR" -maxdepth 1 -type f \
        \( -name "${PROJECT_NAME}-${APP_ENV}-*.sql.gz" -o -name "${PROJECT_NAME}-${APP_ENV}-*.sql.gz.sha256" \) \
        -mtime +"$BACKUP_RETENTION_DAYS" -delete
fi

echo "[backup-db] Backup concluido: ${FINAL}"
echo "[backup-db] Checksum: ${FINAL}.sha256"
echo "[backup-db] Retencao: ${BACKUP_RETENTION_DAYS} dias"
