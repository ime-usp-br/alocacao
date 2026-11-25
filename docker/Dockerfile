# syntax=docker/dockerfile:1

# -----------------------------------------------------------------------------
# Imagem unica de runtime da aplicacao (web + worker).
# Nao contem banco de dados. O banco e externo, acessado por dominio.
# -----------------------------------------------------------------------------

FROM php:7.4-fpm-bullseye AS base

ENV DEBIAN_FRONTEND=noninteractive

# Bullseye esta em archive; usar o snapshot garante builds reproduziveis.
RUN printf 'deb http://archive.debian.org/debian bullseye main\ndeb http://archive.debian.org/debian-security bullseye-security main\n' \
        > /etc/apt/sources.list \
    && printf 'Acquire::Check-Valid-Until "false";\n' \
        > /etc/apt/apt.conf.d/99archive

RUN apt-get update && apt-get install -y --no-install-recommends \
        bash \
        ca-certificates \
        curl \
        git \
        unzip \
        zip \
        supervisor \
        nginx \
        default-mysql-client \
        postgresql-client \
        libpng-dev \
        libonig-dev \
        libxml2-dev \
        libzip-dev \
        libfreetype6-dev \
        libjpeg62-turbo-dev \
        freetds-dev \
        freetds-common \
        libpq-dev \
        libssl-dev \
        $PHPIZE_DEPS \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" gd pdo_mysql mbstring exif pcntl bcmath zip opcache pdo_pgsql \
    && ln -sf "/usr/lib/$(gcc -print-multiarch)/libsybdb.so" /usr/lib/libsybdb.so \
    && SYBASE=/usr docker-php-ext-install pdo_dblib \
    && pecl install redis-5.3.7 \
    && docker-php-ext-enable redis \
    && apt-get purge -y --auto-remove $PHPIZE_DEPS \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# -----------------------------------------------------------------------------
# Dependencias PHP de producao
# -----------------------------------------------------------------------------
FROM base AS vendor

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_NO_INTERACTION=1

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY composer.json composer.lock ./

RUN composer install \
        --no-dev \
        --no-scripts \
        --prefer-dist \
        --no-progress \
        --optimize-autoloader

COPY . .

RUN mkdir -p bootstrap/cache public/vendor \
    && php artisan package:discover --ansi \
    && php artisan vendor:publish --provider="Uspdev\UspTheme\ServiceProvider" --tag=assets --force

# -----------------------------------------------------------------------------
# Dependencias de desenvolvimento (somente para a imagem de testes)
# -----------------------------------------------------------------------------
FROM base AS vendor-dev

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_NO_INTERACTION=1

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY composer.json composer.lock ./

RUN composer install \
        --no-scripts \
        --prefer-dist \
        --no-progress \
        --optimize-autoloader

COPY . .

RUN mkdir -p \
        bootstrap/cache \
        storage/framework/views \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/logs \
    && php artisan package:discover --ansi

# -----------------------------------------------------------------------------
# Runtime final
#
# Os assets de front-end sao versionados em public/ (o fonte em resources/ e
# apenas um stub). Portanto nao ha etapa de Node no build de producao; as
# ferramentas de build de PHP tambem ficam fora desta imagem final.
# -----------------------------------------------------------------------------
FROM base AS runtime

WORKDIR /var/www

COPY docker/php/production.ini /usr/local/etc/php/conf.d/zz-alocacao.ini
COPY docker/php/fpm-pool.conf /usr/local/etc/php-fpm.d/zz-alocacao.conf
COPY docker/nginx/nginx.conf /etc/nginx/nginx.conf
COPY docker/supervisor/supervisord.conf /etc/supervisor/supervisord.conf

COPY --chown=www-data:www-data . /var/www
COPY --from=vendor --chown=www-data:www-data /app/vendor /var/www/vendor
COPY --from=vendor --chown=www-data:www-data /app/public/vendor /var/www/public/vendor

RUN mkdir -p \
        bootstrap/cache \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/testing \
        storage/framework/views \
        storage/logs \
        storage/backups \
        /tmp/nginx/conf.d \
        /tmp/nginx/client_body \
        /tmp/nginx/proxy \
        /tmp/nginx/fastcgi \
        /tmp/nginx/uwsgi \
        /tmp/nginx/scgi \
    && chown www-data:www-data /var/www \
    && chown -R www-data:www-data /var/www/storage /var/www/bootstrap/cache /var/www/public /tmp/nginx \
    && chmod +x /var/www/docker/entrypoint.sh /var/www/docker/exec-as-www-data.sh /var/www/scripts/*.sh

USER www-data

EXPOSE 8080 9000

ENTRYPOINT ["/var/www/docker/entrypoint.sh"]

# -----------------------------------------------------------------------------
# Alvo de testes: mesma imagem, com dependencias de desenvolvimento.
# -----------------------------------------------------------------------------
FROM runtime AS test

COPY --from=vendor-dev --chown=www-data:www-data /app/vendor /var/www/vendor
