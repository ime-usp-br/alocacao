#!/usr/bin/env bash
# Valida a conexao com o banco externo por dominio.
set -euo pipefail

SCRIPT_DIR="$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)"

DB_WAIT_TIMEOUT="${DB_WAIT_TIMEOUT:-10}" \
DB_WAIT_INTERVAL="${DB_WAIT_INTERVAL:-1}" \
    "$SCRIPT_DIR/wait-for-db.sh"

echo "[db-check] OK: banco externo acessivel."
