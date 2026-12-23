#!/bin/sh
# -----------------------------------------------------------------------------
# Entrypoint unico da aplicacao (web e worker).
# O banco e externo e e aguardado por dominio; nao existe banco na stack.
# -----------------------------------------------------------------------------
set -eu

log() {
    printf '[entrypoint] %s %s\n' "$(date -Iseconds)" "$*"
}

fatal() {
    printf '[entrypoint] ERRO: %s\n' "$*" >&2
    exit 1
}

is_true() {
    case "${1:-}" in
        true|TRUE|True|1|yes|YES|Yes) return 0 ;;
        *) return 1 ;;
    esac
}

: "${APP_ENV:?APP_ENV obrigatorio (dev|homolog|prod)}"
: "${APP_KEY:?APP_KEY obrigatorio; configure no Portainer}"
: "${WEB_PORT:=8080}"
: "${CONTAINER_ROLE:=web}"

case "$APP_ENV" in
    dev|homolog|prod) ;;
    *) fatal "APP_ENV invalido: '$APP_ENV' (use dev, homolog ou prod)" ;;
esac

case "$CONTAINER_ROLE" in
    web|worker|worker-long) ;;
    *) fatal "CONTAINER_ROLE invalido: '$CONTAINER_ROLE' (use web, worker ou worker-long)" ;;
esac

case "$WEB_PORT" in
    ''|*[!0-9]*) fatal "WEB_PORT invalido: '$WEB_PORT'" ;;
esac
if [ "$WEB_PORT" -lt 1024 ]; then
    fatal "WEB_PORT deve ser >= 1024 (o container roda como usuario nao-root)."
fi

# Guarda de seguranca centralizada: fora de dev, defaults inseguros sao recusados
# antes de iniciar web ou worker.
if [ "$APP_ENV" != "dev" ]; then
    if is_true "${APP_DEBUG:-false}"; then
        fatal "APP_DEBUG=true somente e permitido em APP_ENV=dev (ambiente atual: ${APP_ENV})."
    fi
    if is_true "${RUN_SEEDERS:-false}"; then
        fatal "RUN_SEEDERS=true somente e permitido em APP_ENV=dev (ambiente atual: ${APP_ENV})."
    fi
    if ! is_true "${SESSION_SECURE_COOKIE:-false}"; then
        fatal "SESSION_SECURE_COOKIE deve ser true fora de APP_ENV=dev (ambiente atual: ${APP_ENV})."
    fi
fi

log "APP_ENV=${APP_ENV} CONTAINER_ROLE=${CONTAINER_ROLE}"

# Diretorios persistentes/volateis que a aplicacao precisa escrever.
mkdir -p \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/testing \
    storage/framework/views \
    storage/logs \
    storage/backups \
    bootstrap/cache

# O banco e externo: falha cedo e com mensagem clara se o dominio nao responder.
log "Aguardando banco externo..."
bash /var/www/scripts/wait-for-db.sh

if [ "$CONTAINER_ROLE" = "worker" ]; then
    log "Iniciando queue worker default (sem migrations, sem seeders)."
    exec php artisan queue:work --queue=default --tries=3 --sleep=3 --timeout=900 --max-time=3600
fi

if [ "$CONTAINER_ROLE" = "worker-long" ]; then
    log "Iniciando queue worker long (sem migrations, sem seeders)."
    exec php artisan queue:work --queue=long --tries=3 --sleep=3 --timeout=900 --max-time=3600
fi

# -----------------------------------------------------------------------------
# Papel web: prepara a aplicacao e inicia nginx + php-fpm via supervisor.
# -----------------------------------------------------------------------------
php artisan storage:link >/dev/null 2>&1 || true

if is_true "${RUN_MIGRATIONS:-false}"; then
    log "Executando migrations (RUN_MIGRATIONS=true)."
    php artisan migrate --force
else
    log "Migrations desabilitadas (RUN_MIGRATIONS=false)."
fi

if is_true "${RUN_SEEDERS:-false}"; then
    log "Executando seeders (RUN_SEEDERS=true, APP_ENV=dev)."
    php artisan db:seed --force
else
    log "Seeders desabilitados (RUN_SEEDERS=false)."
fi

if is_true "${WARM_CACHE:-false}"; then
    log "Aquecendo cache de configuracao e views (WARM_CACHE=true)."
    php artisan config:cache
    php artisan view:cache
else
    log "Aquecimento de cache desabilitado (WARM_CACHE=false)."
    php artisan config:clear >/dev/null 2>&1 || true
    php artisan view:clear >/dev/null 2>&1 || true
fi

mkdir -p \
    /tmp/nginx/conf.d \
    /tmp/nginx/client_body \
    /tmp/nginx/proxy \
    /tmp/nginx/fastcgi \
    /tmp/nginx/uwsgi \
    /tmp/nginx/scgi

log "Renderizando nginx para a porta interna ${WEB_PORT}."
sed "s/__WEB_PORT__/${WEB_PORT}/g" /var/www/docker/nginx/default.conf.template \
    > /tmp/nginx/conf.d/default.conf

log "Iniciando nginx e php-fpm."
exec supervisord -c /etc/supervisor/supervisord.conf
