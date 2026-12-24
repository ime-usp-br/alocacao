SHELL := /usr/bin/env bash

COMPOSE ?= docker compose
APP_ENV ?= $(shell grep -E '^APP_ENV=' .env 2>/dev/null | tail -1 | cut -d= -f2- | tr -d '"' | tr -d "'")
ifeq ($(strip $(APP_ENV)),)
APP_ENV := dev
endif

COMPOSE_PROJECT_NAME ?= alocacao-$(APP_ENV)
COMPOSE_TEST_PROJECT_NAME ?= alocacao-test

export COMPOSE_PROJECT_NAME
export APP_ENV

.PHONY: help up down ps logs migrate seed test health shell config prod-check db-check backup-db restore-db ci composer-audit npm-audit coverage-check

help:
	@echo "Alvos: up down ps logs migrate seed test health shell config prod-check db-check backup-db restore-db ci composer-audit npm-audit coverage-check"
	@echo "Variaveis do ambiente vem do shell ou do .env local (opcional). Em deploy, use o Portainer."

config:
	$(COMPOSE) config --quiet
	@echo "config: OK"

prod-check: config
	./scripts/prod-check.sh

up:
	$(COMPOSE) up -d --build

down:
	$(COMPOSE) down --remove-orphans

ps:
	$(COMPOSE) ps

logs:
	$(COMPOSE) logs -f --tail=200 app worker

migrate:
	$(COMPOSE) exec -T app php artisan migrate --force

seed:
	@if [ "$(APP_ENV)" = "prod" ]; then echo "Seeders proibidos em producao." >&2; exit 1; fi
	$(COMPOSE) exec -T app php artisan db:seed --force

test:
	$(COMPOSE) -p "$(COMPOSE_TEST_PROJECT_NAME)" -f docker-compose.test.yml run --rm --build test

composer-audit:
	composer run audit

npm-audit:
	npm run audit

coverage-check:
	php scripts/check-coverage.php --min-coverage=80

ci:
	$(MAKE) test
	$(MAKE) composer-audit
	$(MAKE) npm-audit
	$(MAKE) coverage-check

health:
	$(COMPOSE) exec -T app /var/www/scripts/healthcheck.sh

shell:
	$(COMPOSE) exec app sh

db-check:
	$(COMPOSE) exec -T app /var/www/scripts/db-check.sh

backup-db:
	$(COMPOSE) exec -T app /var/www/scripts/backup-db.sh

restore-db:
	@if [ -z "$(FILE)" ]; then echo "Uso: make restore-db FILE=/var/www/storage/backups/<arquivo>.sql.gz" >&2; exit 1; fi
	$(COMPOSE) exec app /var/www/scripts/restore-db.sh $(if $(filter true,$(CONFIRM_PROD)),--confirm-prod,) "$(FILE)"
