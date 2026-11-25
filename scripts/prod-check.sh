#!/usr/bin/env bash
# Valida que a stack de deploy respeita o contrato (sem banco, portas, binds etc.).
set -euo pipefail

ROOT_DIR="$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)"
cd "$ROOT_DIR"

COMPOSE="docker-compose.yml"
failures=0

fail() {
    printf 'FALHA: %s\n' "$*" >&2
    failures=$((failures + 1))
}

ok() {
    printf 'OK: %s\n' "$*"
}

[ -f "$COMPOSE" ] || { echo "FALHA: $COMPOSE nao encontrado" >&2; exit 1; }

if grep -Eq '^[[:space:]]+(db|mysql|mariadb|postgres|postgresql|redis):[[:space:]]*$' "$COMPOSE"; then
    fail "servico de banco/cache encontrado em $COMPOSE"
else
    ok "sem servico de banco/cache"
fi

if grep -Eq '^[[:space:]]+ports:' "$COMPOSE"; then
    fail "portas publicadas encontradas em $COMPOSE"
else
    ok "sem portas publicadas"
fi

if grep -Eq '^[[:space:]]+env_file:' "$COMPOSE"; then
    fail "env_file encontrado em $COMPOSE"
else
    ok "sem env_file"
fi

if grep -Eq '\.:/' "$COMPOSE" || grep -Eq '^[[:space:]]+-[[:space:]]*\./' "$COMPOSE"; then
    fail "bind mount de codigo encontrado em $COMPOSE"
else
    ok "sem bind mount de codigo"
fi

if grep -Eq '^[[:space:]]+db:[[:space:]]*$' "$COMPOSE"; then
    fail "rede 'db' encontrada em $COMPOSE"
else
    ok "sem rede db"
fi

if grep -Eq 'depends_on:[[:space:]]*$' "$COMPOSE" && grep -A5 'depends_on:' "$COMPOSE" | grep -Eq '^[[:space:]]+-[[:space:]]*(db|mysql|mariadb|postgres|postgresql)[[:space:]]*$'; then
    fail "depends_on de banco encontrado"
else
    ok "sem depends_on de banco"
fi

if [ -f docker-compose.db.yml ]; then
    fail "docker-compose.db.yml presente no projeto"
else
    ok "sem docker-compose.db.yml"
fi

for forbidden_env in .env.dev .env.homolog .env.prod; do
    if [ -f "$forbidden_env" ]; then
        fail "arquivo de ambiente versionado indevido: $forbidden_env"
    fi
done
ok "sem .env.dev/.env.homolog/.env.prod"

if grep -Eq 'DB_HOST:[[:space:]]*["'\'']?(db|mysql|mariadb|postgres|postgresql|localhost)["'\'']?[[:space:]]*$' "$COMPOSE"; then
    fail "DB_HOST aponta para nome de servico/localhost no compose"
else
    ok "DB_HOST sem nome de servico/localhost no compose"
fi

literal_env_values="$(grep -nE '^[[:space:]]+(APP_ENV|APP_DEBUG|APP_URL|DB_HOST|RUN_SEEDERS|RUN_MIGRATIONS|WARM_CACHE):[[:space:]]*[^$]' "$COMPOSE" | grep -v '\${' || true)"
if [ -n "$literal_env_values" ]; then
    printf '%s\n' "$literal_env_values" >&2
    fail "valores literais de ambiente encontrados no compose"
else
    ok "sem valores literais de ambiente no compose"
fi

compose_variants="$(find . -maxdepth 1 -name 'docker-compose*.yml' -printf '%f\n' | sort | grep -Ev '^(docker-compose\.yml|docker-compose\.test\.yml|docker-compose\.override\.yml)$' || true)"
if [ -n "$compose_variants" ]; then
    printf '%s\n' "$compose_variants" >&2
    fail "variantes de compose por ambiente encontradas"
else
    ok "sem variantes de compose por ambiente"
fi

if [ -f .env.example ]; then
    example_host="$(grep -E '^DB_HOST=' .env.example | head -1 | cut -d= -f2- | tr -d '"'\''' | tr -d '[:space:]')"
    case "$example_host" in
        ''|db|mysql|mariadb|postgres|postgresql|localhost|127.0.0.1)
            fail ".env.example usa DB_HOST='${example_host}' (deve ser um dominio)" ;;
        *.*)
            ok ".env.example usa DB_HOST de dominio (${example_host})" ;;
        *)
            fail ".env.example usa DB_HOST sem dominio: ${example_host}" ;;
    esac
else
    fail ".env.example ausente"
fi

for file in docs/deploy/BRANCHES.md docs/deploy/branches.md; do
    [ ! -f "$file" ] || fail "documento de mapeamento de branches presente: $file"
done
ok "sem documento de mapeamento de branches"

if [ "$failures" -ne 0 ]; then
    printf '\n%d verificacao(oes) falharam.\n' "$failures" >&2
    exit 1
fi

echo
echo "prod-check: contrato de deploy OK."
