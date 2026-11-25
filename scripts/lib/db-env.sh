#!/usr/bin/env bash
# Normaliza as variaveis de banco usadas pelos scripts operacionais.
# Nao imprime credenciais e nao usa a URL completa em argumentos de processo.

db_fail() {
    printf 'ERRO: %s\n' "$*" >&2
    exit 1
}

db_require() {
    local name="$1"
    local value="${!name:-}"
    [ -n "$value" ] || db_fail "variavel obrigatoria ausente: ${name}"
}

resolve_db_env() {
    DB_NAME="${DB_NAME:-}"
    DB_USER="${DB_USER:-}"
    DB_PASS="${DB_PASS:-}"
    DB_DATABASE="${DB_DATABASE:-$DB_NAME}"
    DB_USERNAME="${DB_USERNAME:-$DB_USER}"
    DB_PASSWORD="${DB_PASSWORD:-$DB_PASS}"

    if [ -n "${DATABASE_URL:-}" ]; then
        command -v php >/dev/null 2>&1 || \
            db_fail "DATABASE_URL definida, mas o PHP nao esta disponivel para interpreta-la"

        local parsed
        parsed="$(php -r '
            $url = getenv("DATABASE_URL");
            $p = parse_url($url);
            if ($p === false || empty($p["scheme"])) {
                fwrite(STDERR, "DATABASE_URL invalida\n");
                exit(1);
            }
            $scheme = strtolower($p["scheme"]);
            if (in_array($scheme, ["mysql", "mariadb"], true)) {
                $connection = "mysql";
                $port = "3306";
            } elseif (in_array($scheme, ["pgsql", "postgres", "postgresql"], true)) {
                $connection = "pgsql";
                $port = "5432";
            } else {
                fwrite(STDERR, "scheme de banco nao suportado\n");
                exit(1);
            }
            $values = [
                "DB_CONNECTION" => $connection,
                "DB_HOST" => $p["host"] ?? "",
                "DB_PORT" => isset($p["port"]) ? (string) $p["port"] : $port,
                "DB_DATABASE" => ltrim($p["path"] ?? "", "/"),
                "DB_USERNAME" => rawurldecode($p["user"] ?? ""),
                "DB_PASSWORD" => rawurldecode($p["pass"] ?? ""),
            ];
            foreach ($values as $key => $value) {
                if ($value !== "") {
                    printf("%s=%s\n", $key, escapeshellarg($value));
                }
            }
        ')" || db_fail "nao foi possivel interpretar DATABASE_URL"

        eval "$parsed"
    fi

    DB_CONNECTION="${DB_CONNECTION:-mysql}"
    DB_PORT="${DB_PORT:-$([ "$DB_CONNECTION" = "pgsql" ] && echo 5432 || echo 3306)}"
}

db_connection_kind() {
    case "${DB_CONNECTION:-}" in
        mysql|mariadb) echo "mysql" ;;
        pgsql|postgres|postgresql) echo "pgsql" ;;
        sqlite) echo "sqlite" ;;
        *) echo "unsupported" ;;
    esac
}

db_validate_host() {
    case "${DB_HOST:-}" in
        ''|db|mysql|mariadb|postgres|postgresql|localhost|127.0.0.1|::1)
            db_fail "DB_HOST='${DB_HOST:-}' nao e permitido. Use o dominio do banco externo (ex.: db-dev.<dominio>)."
            ;;
    esac
}
