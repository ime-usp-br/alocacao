#!/bin/sh
# Executa comandos dentro do container app como www-data.
#
# Uso:
#   ./docker/exec-as-www-data.sh php artisan migrate
#   ./docker/exec-as-www-data.sh sh
set -eu

if [ "$#" -eq 0 ]; then
    echo "Uso: $0 <comando> [args...]" >&2
    exit 1
fi

CONTAINER_ID="$(docker compose ps -q app 2>/dev/null || true)"
if [ -z "$CONTAINER_ID" ]; then
    echo "Container 'app' nao esta rodando. Execute: make up" >&2
    exit 1
fi

exec docker exec -u www-data "$CONTAINER_ID" "$@"
