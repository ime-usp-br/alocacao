#!/usr/bin/env bash
# Restore padronizado do banco externo do projeto.
# Operacao destrutiva: exige confirmacao explicita; em prod exige --confirm-prod.
set -euo pipefail

SCRIPT_DIR="$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)"
# shellcheck source=scripts/lib/db-env.sh
. "$SCRIPT_DIR/lib/db-env.sh"

usage() {
    cat <<'EOF'
Uso: restore-db.sh [--confirm-prod] <arquivo.sql.gz|arquivo.sql>

  --confirm-prod  confirmacao adicional obrigatoria quando APP_ENV=prod.
EOF
}

CONFIRM_PROD=false
BACKUP_FILE=""
for arg in "$@"; do
    case "$arg" in
        --confirm-prod) CONFIRM_PROD=true ;;
        -h|--help) usage; exit 0 ;;
        *) [ -z "$BACKUP_FILE" ] || db_fail "apenas um arquivo de backup e aceito"; BACKUP_FILE="$arg" ;;
    esac
done

[ -n "$BACKUP_FILE" ] || { usage >&2; exit 1; }
[ -f "$BACKUP_FILE" ] || db_fail "arquivo de backup nao encontrado: $BACKUP_FILE"

case "$BACKUP_FILE" in
    *.sql.gz|*.sql) ;;
    *) db_fail "extensao invalida; use .sql.gz ou .sql" ;;
esac

resolve_db_env

PROJECT_NAME="${PROJECT_NAME:-alocacao}"
APP_ENV="${APP_ENV:-}"
KIND="$(db_connection_kind)"

[ -n "$APP_ENV" ] || db_fail "APP_ENV obrigatorio"
[ "$KIND" != "sqlite" ] || db_fail "restore de SQLite nao e suportado por este script"
[ "$KIND" != "unsupported" ] || db_fail "DB_CONNECTION nao suportado: ${DB_CONNECTION:-<vazio>}"

db_require DB_HOST
db_require DB_PORT
db_require DB_DATABASE
db_require DB_USERNAME
db_validate_host

CHECKSUM_FILE="${BACKUP_FILE}.sha256"
if [ -f "$CHECKSUM_FILE" ]; then
    echo "[restore-db] Validando checksum..."
    ( cd "$(dirname -- "$BACKUP_FILE")" && sha256sum -c "$(basename -- "$CHECKSUM_FILE")" )
else
    echo "[restore-db] AVISO: checksum .sha256 nao encontrado; seguindo sem validacao."
fi

if [[ "$BACKUP_FILE" == *.sql.gz ]]; then
    gzip -t "$BACKUP_FILE" || db_fail "arquivo gzip invalido"
fi

if [ "$APP_ENV" = "prod" ] && [ "$CONFIRM_PROD" != true ]; then
    db_fail "APP_ENV=prod exige a flag --confirm-prod"
fi

cat <<EOF
[restore-db] ATENCAO: operacao DESTRUTIVA.
[restore-db] Projeto : ${PROJECT_NAME}
[restore-db] Ambiente: ${APP_ENV}
[restore-db] Destino : ${DB_CONNECTION} ${DB_HOST}:${DB_PORT}/${DB_DATABASE}
[restore-db] Arquivo : ${BACKUP_FILE}
EOF

expected="restore ${APP_ENV} ${DB_DATABASE}"
printf "Digite '%s' para confirmar: " "$expected"
read -r answer
[ "$answer" = "$expected" ] || db_fail "confirmacao nao corresponde; restore cancelado"

if [ "$APP_ENV" = "prod" ]; then
    printf "Confirmacao adicional de PRODUCAO. Digite 'CONFIRMO PRODUCAO': "
    read -r prod_answer
    [ "$prod_answer" = "CONFIRMO PRODUCAO" ] || db_fail "confirmacao de producao invalida; restore cancelado"
fi

TMP_SQL="$(mktemp)"
cleanup() {
    rm -f "$TMP_SQL"
}
trap cleanup EXIT HUP INT TERM

if [[ "$BACKUP_FILE" == *.sql.gz ]]; then
    gunzip -c "$BACKUP_FILE" > "$TMP_SQL"
else
    cp "$BACKUP_FILE" "$TMP_SQL"
fi

echo "[restore-db] Restaurando..."
case "$KIND" in
    mysql)
        MYSQL_PWD="${DB_PASSWORD:-}" mysql \
            --host="$DB_HOST" \
            --port="$DB_PORT" \
            --user="$DB_USERNAME" \
            "$DB_DATABASE" < "$TMP_SQL"
        ;;
    pgsql)
        PGPASSWORD="${DB_PASSWORD:-}" psql \
            --host="$DB_HOST" \
            --port="$DB_PORT" \
            --username="$DB_USERNAME" \
            --dbname="$DB_DATABASE" \
            --no-password \
            --set=ON_ERROR_STOP=1 \
            --file="$TMP_SQL" >/dev/null
        ;;
esac

echo "[restore-db] Restore concluido. O arquivo de backup foi preservado."
