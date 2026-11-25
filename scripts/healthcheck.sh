#!/usr/bin/env bash
# Valida o endpoint HTTP interno da aplicacao.
set -euo pipefail

WEB_PORT="${WEB_PORT:-8080}"
HEALTHCHECK_PATH="${HEALTHCHECK_PATH:-/health}"
HEALTHCHECK_URL="${HEALTHCHECK_URL:-http://127.0.0.1:${WEB_PORT}${HEALTHCHECK_PATH}}"
HEALTHCHECK_TIMEOUT="${HEALTHCHECK_TIMEOUT:-5}"

body="$(mktemp)"
trap 'rm -f "$body"' EXIT

status="$(curl --silent --show-error --output "$body" --write-out '%{http_code}' \
    --max-time "$HEALTHCHECK_TIMEOUT" "$HEALTHCHECK_URL" || echo "000")"

if [ "$status" != "200" ]; then
    echo "[healthcheck] FALHA: ${HEALTHCHECK_PATH} retornou HTTP ${status}" >&2
    head -c 500 "$body" >&2 || true
    echo >&2
    exit 1
fi

echo "[healthcheck] OK: ${HEALTHCHECK_PATH} retornou HTTP 200."
