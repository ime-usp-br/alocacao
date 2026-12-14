# Deploy do Sistema de Alocacao

Este documento descreve o contrato unico de deploy para **dev**, **homologacao** e
**producao**. A aplicacao e a mesma nos tres ambientes; mudam apenas os valores das
variaveis configuradas no Portainer.

O comportamento atual consolidado do sistema, com evidencias `arquivo:linha` e a
secao apartada de divergencias conhecidas, esta em
[`docs/visao-do-sistema.md`](../visao-do-sistema.md).

## 1. Arquitetura

```
Internet
  |
  v
Nginx Proxy Manager (NPM)  --HTTP-->  http://alocacao-<env>-web:8080
                                          |
                                          v
                                   container "app" (nginx + php-fpm)
                                          |
                                          | TCP 3306/5432 por dominio DNS
                                          v
                                   banco externo da infraestrutura
                                   (fora da rede Docker da aplicacao)
```

- O NPM e o unico ponto de exposicao HTTP.
- A aplicacao nao publica portas no host.
- O banco nao pertence a esta stack e nao compartilha rede Docker com a aplicacao.
- O worker usa a mesma imagem do `app`, sem portas e sem rede `web`.
- A stack de testes (`docker-compose.test.yml`) e isolada e usa banco efemero.

## 2. Arquivos do contrato

| Arquivo | Papel |
| --- | --- |
| `docker-compose.yml` | Stack unica de aplicacao (dev/homolog/prod). |
| `docker-compose.test.yml` | Stack isolada de testes com banco efemero. |
| `.env.example` | Contrato unico de variaveis, copiavel para o Portainer. |
| `Makefile` | Operacoes locais padronizadas. |
| `docker/Dockerfile` | Build multi-stage da imagem unica. |
| `docker/entrypoint.sh` | Espera o banco, migrations/seeders/cache e inicio por papel. |
| `docker/nginx/`, `docker/php/`, `docker/supervisor/` | Runtime HTTP. |
| `scripts/wait-for-db.sh` | Espera o banco externo por dominio. |
| `scripts/healthcheck.sh` | Valida o endpoint `/health`. |
| `scripts/db-check.sh` | Valida a conexao com o banco externo. |
| `scripts/backup-db.sh` | Backup local padronizado do projeto (complementar ao backup central da infraestrutura). |
| `scripts/restore-db.sh` | Restore padronizado e destrutivo. |
| `scripts/prod-check.sh` | Verifica o contrato da stack. |

Nao existe `docker-compose.db.yml`, servico `db` no compose de deploy, rede `db`
nem documento vivo de mapeamento de branches.

## 3. Ambientes

| Item | dev | homologacao | producao |
| --- | --- | --- | --- |
| Branch alvo | `master` (atual) | `master` | `master` |
| Stack no Portainer | `alocacao-dev` | `alocacao-homolog` | `alocacao-prod` |
| Alias na rede `web` | `alocacao-dev-web` | `alocacao-homolog-web` | `alocacao-prod-web` |
| Banco (dominio) | `db-dev.<dominio>` | `db-homolog.<dominio>` | `db.<dominio>` |
| NPM Proxy Host | `dev.<dominio>` | `homolog.<dominio>` | `<dominio>` |
| `APP_ENV` | `dev` | `homolog` | `prod` |
| `APP_DEBUG` | `true` | `false` | `false` |
| `RUN_MIGRATIONS` | `true` | `true` | `true` |
| `RUN_SEEDERS` | `true` | `false` | `false` |
| `WARM_CACHE` | `false` | `true` | `true` |
| `LOG_LEVEL` | `debug` | `info` | `info` |

> **Nao identificado no repositorio:** os dominios reais, a infraestrutura dos tres
> ambientes e a localizacao da producao atual. Os valores `<dominio>` devem ser
> substituidos pelos dominios fornecidos pela infraestrutura.

A branch alvo e a branch atual (`master`). `main`/`master` e a referencia estavel;
as demais branches sao temporarias. Nao ha documento de mapeamento de branches.

### Producao atual

Nao ha evidencias, no repositorio, de producao em outra branch ou infraestrutura.
Se existir uma producao temporaria fora deste padrao, ela **nao deve ser alterada**
por este trabalho. O cutover, se necessario, deve ser planejado separadamente
(dados, DNS, NPM, segredos, migrations, janela e rollback), conforme a secao 11.

## 4. Variaveis

O arquivo `.env.example` e o contrato completo. As variaveis obrigatorias usam
`${VAR:?mensagem}` no compose; a stack nao sobe sem elas.

### 4.1 Principais variaveis por ambiente

| Variavel | Obrigatoria | dev | homologacao | producao | Secreta | Observacoes |
| --- | --- | --- | --- | --- | --- | --- |
| `APP_ENV` | sim | `dev` | `homolog` | `prod` | nao | Scripts, documentacao e labels. |
| `APP_DEBUG` | sim | `true` | `false` | `false` | nao | Nunca `true` fora de dev. |
| `APP_KEY` | sim | valor proprio | valor proprio | valor proprio | sim | `php artisan key:generate --show`. |
| `APP_URL` | sim | `https://dev.<dominio>` | `https://homolog.<dominio>` | `https://<dominio>` | nao | URL publica no NPM. |
| `TZ` | sim | `America/Sao_Paulo` | `America/Sao_Paulo` | `America/Sao_Paulo` | nao | Container e PHP. |
| `WEB_PORT` | sim | `8080` | `8080` | `8080` | nao | Porta interna do app. |
| `DB_CONNECTION` | sim | `mysql` | `mysql` | `mysql` | nao | `mysql` ou `pgsql`. |
| `DB_HOST` | sim | `db-dev.<dominio>` | `db-homolog.<dominio>` | `db.<dominio>` | nao | Dominio DNS, nunca servico Compose. |
| `DB_PORT` | sim | `3306` | `3306` | `3306` | nao | Porta do banco externo. |
| `DB_DATABASE` | sim | `alocacao_dev` | `alocacao_homolog` | `alocacao` | nao | Fornecido pela infra. |
| `DB_USERNAME` | sim | `alocacao_dev` | `alocacao_homolog` | `alocacao` | sim | Fornecido pela infra. |
| `DB_PASSWORD` | sim | valor da infra | valor da infra | valor da infra | sim | Somente no Portainer. |
| `DATABASE_URL` | nao | vazio | vazio | vazio | sim | Alternativa a `DB_*`. |
| `CACHE_DRIVER` | sim | `file` | `file` ou `redis` | `file` ou `redis` | nao | Redis externo, se usado. |
| `QUEUE_CONNECTION` | sim | `database` | `database` | `database` | nao | Worker processa a fila. |
| `SESSION_DRIVER` | sim | `file` | `file` ou `redis` | `file` ou `redis` | nao | Redis externo, se usado. |
| `SESSION_SECURE_COOKIE` | sim | `false` | `true` | `true` | nao | HTTPS no NPM. |
| `LOG_CHANNEL` | sim | `stderr` | `stderr` | `stderr` | nao | Logs em stdout/stderr. |
| `SALAS_API_URL` | sim | `https://salas.ime.usp.br` | idem | idem | nao | Validada por `SalasApiClient::validateConfiguration()`, chamada no construtor (`app/Services/SalasApiClient.php:21-27,443-449`); o compose a exige (`docker-compose.yml:93`). Nao ha validacao no boot global do framework. |
| `RUN_MIGRATIONS` | sim | `true` | `true` | `true` | nao | Apenas no papel `web`. |
| `RUN_SEEDERS` | sim | `true` | `false` | `false` | nao | O entrypoint recusa seeders fora de dev. |
| `WARM_CACHE` | sim | `false` | `true` | `true` | nao | `config:cache` + `view:cache`. |
| `BACKUP_DIR` | nao | `/var/www/storage/backups` | idem | idem | nao | Dentro do volume de storage. |
| `BACKUP_RETENTION_DAYS` | nao | `7` | `7` | `7` | nao | Retencao local do projeto. |

As demais variaveis (SALAS, SKULD, solver, SenhaUnica, Replicado, e-mail, Redis)
estao documentadas e agrupadas em `.env.example`.

### 4.2 Mapeamento do ambiente no framework

O Laravel recebe o mesmo `APP_ENV` do deploy (`dev`, `homolog` ou `prod`). O
comportamento de producao e garantido por `APP_DEBUG=false`, `LOG_CHANNEL=stderr`
e pelas configuracoes explicitas do compose. Nao ha uso de
`App::environment('production')` na aplicacao. Nao crie uma segunda variavel com
valor divergente para a mesma finalidade.

### 4.3 Regras de segredo

- O repositorio contem apenas `.env.example`, com placeholders.
- Segredos ficam no campo de variaveis da stack no Portainer.
- Nao crie `.env`, `.env.dev`, `.env.homolog` ou `.env.prod` no servidor.
- Nao logue senhas, tokens, PII ou connection strings completas.
- Para migrar a um secret manager no futuro, mantenha os mesmos nomes de variaveis.

## 5. Checklist do Portainer

1. Criar a rede externa `web`, se ainda nao existir:
   `docker network create web` (somente na infra, uma vez por host).
2. Criar a stack da aplicacao a partir do repositorio, branch `master`,
   usando `docker-compose.yml`.
3. No campo de variaveis da stack, colar o conteudo de `.env.example` e
   substituir os valores pelo ambiente. **Nao** enviar arquivo `.env`.
4. Configurar `DB_HOST` com o dominio do banco daquele ambiente e validar DNS.
5. Configurar `APP_KEY`, `APP_URL`, `DB_*` e os segredos de integracao.
6. Configurar o Proxy Host no NPM (secao 6).
7. Implantar a stack e aguardar o healthcheck ficar `healthy`.
8. Rodar migrations (`RUN_MIGRATIONS=true` ja executa no boot; para manual:
   `make migrate` em ambiente local conectado).
9. Fazer smoke test (`/`, `/health`).
10. Registrar stack, dominio, branch, imagem/tag e data do deploy.

## 6. Checklist do NPM

Para cada ambiente, criar um Proxy Host:

- dev: `dev.<dominio>` -> `http://alocacao-dev-web:8080`
- homologacao: `homolog.<dominio>` -> `http://alocacao-homolog-web:8080`
- producao: `<dominio>` -> `http://alocacao-prod-web:8080`

Configurar:

- TLS (Let's Encrypt ou certificado da infra), HTTPS obrigatorio e HSTS.
- `client_max_body_size` de no minimo `20M` (o app aceita 20M).
- Timeouts de leitura/escrita de pelo menos 300s (relatorios e solver).
- Cabecalhos `X-Forwarded-For`, `X-Forwarded-Proto`, `X-Forwarded-Host`.
- WebSocket apenas se a funcionalidade for necessaria.
- Nunca apontar para nome de container instavel; use o alias
  `alocacao-<env>-web`.
- O NPM nao expoe banco. O banco tem DNS e porta proprios, fora do NPM.

## 7. Banco externo por dominio

O banco e responsabilidade da infraestrutura: criacao do banco, usuario,
permissoes, DNS, backup central e monitoramento. O projeto nao cria, nao sobe e
nao gerencia essa stack.

Para solicitar banco/usuario a infra, informe:

- projeto: `alocacao`;
- ambiente: dev, homologacao ou producao;
- banco: `alocacao_dev`, `alocacao_homolog` ou `alocacao`;
- usuario dedicado do projeto;
- permissoes: DDL/DML no banco do projeto (migrations);
- origem permitida: containers da rede `web` do host da aplicacao;
- dominio DNS do banco e porta;
- politica de backup central e janela de manutencao.

### Validar DNS dentro do container

Com a stack no ar:

```bash
docker compose exec app getent hosts "$DB_HOST"
docker compose exec app /var/www/scripts/db-check.sh
```

Ou, sem revelar a senha:

```bash
docker compose exec app php -r 'echo gethostbyname(getenv("DB_HOST")), PHP_EOL;'
```

Se o dominio nao resolver, a infra deve fornecer DNS interno ou endereco
acessivel. **Nao use `extra_hosts` em producao** e nao use rede Docker
compartilhada com o banco.

## 8. Migrations, healthcheck e smoke test

Migrations no boot (papel `web`):

```bash
RUN_MIGRATIONS=true
```

Manual (a partir de uma maquina com acesso ao ambiente):

```bash
make migrate
```

Se houver mais de uma replica `web`, deixe `RUN_MIGRATIONS=false` nas replicas
adicionais para evitar execucao concorrente.

Healthcheck:

```bash
make health
# ou dentro do container:
docker compose exec app /var/www/scripts/healthcheck.sh
```

O endpoint e `GET /health`, que valida a conexao com o banco. O compose usa esse
endpoint no `HEALTHCHECK`; NPM e monitoramento devem usar o mesmo caminho.

Smoke test:

```bash
curl -fsS "https://dev.<dominio>/health"
curl -fsSI "https://dev.<dominio>/"
```

## 9. Backup e restore

### 9.1 Politica

- Os scripts deste repositorio (`scripts/backup-db.sh` e `scripts/restore-db.sh`) operam backups **locais** do projeto (no volume de storage, com retencao local configurada por `BACKUP_RETENTION_DAYS`, padrao `7` dias).
- Eles **complementam** e **nao substituem** o backup central da infraestrutura, cuja existencia, frequencia e retencao nao sao verificaveis no repositorio **[a confirmar]** (condicao faltante: confirmar a politica e os testes de restore da infraestrutura).
- Formato: `<projeto>-<env>-<db>-YYYYmmdd-HHMMSS.sql.gz` + `.sha256`.
- RPO esperado: ate 24h para o backup central; o backup manual do projeto pode
  reduzir isso quando executado antes de mudancas criticas.
- RTO esperado: ate 4h, dependendo do tamanho do banco e da janela da infra.
- O restore nao apaga o arquivo de backup.

### 9.2 Backup

```bash
make backup-db
```

O arquivo fica em `BACKUP_DIR` (padrao `/var/www/storage/backups` no container).
Para copiar para o host:

```bash
docker compose cp app:/var/www/storage/backups ./backups
```

### 9.3 Restore

O restore e destrutivo e exige confirmacao digitada:

```bash
make restore-db FILE=/var/www/storage/backups/alocacao-dev-alocacao_dev-20260101-120000.sql.gz
```

Em `APP_ENV=prod`, alem da confirmacao normal, e obrigatorio:

```bash
make restore-db FILE=/var/www/storage/backups/<arquivo>.sql.gz CONFIRM_PROD=true
```

### 9.4 Teste de restore

1. Gere um backup de um banco de teste.
2. Restaure em um banco de teste isolado.
3. Valide `php artisan migrate:status` e um smoke test.
4. Nunca teste restore no banco central de producao.

## 10. Troca de segredos

1. Atualize o valor no campo de variaveis da stack no Portainer.
2. Reimplante a stack (recriar containers) para o novo valor entrar no processo.
3. Se `APP_KEY` mudar, sessoes/cookies existentes serao invalidados; planeje a janela.
4. Se a senha do banco mudar, atualize no Portainer e valide `make db-check`.
5. Nunca registre o valor antigo ou novo em logs, issues ou commits.

## 11. Cutover de producao temporaria (se aplicavel)

Nao ha producao temporaria identificada no repositorio. Se ela existir:

1. Congelar escritas e gerar backup logico do banco atual.
2. Criar banco/usuario/DNS na infraestrutura alvo.
3. Restaurar os dados e validar migrations.
4. Configurar a stack e as variaveis no Portainer (sem `.env`).
5. Criar/ajustar o Proxy Host no NPM para `alocacao-prod-web:8080`.
6. Testar `/health`, login e fluxos criticos em homologacao.
7. Trocar DNS com TTL baixo e janela acordada.
8. Rollback: reverter DNS/NPM para a infra antiga e manter o banco antigo intacto.
9. A producao temporaria nao deve ser alterada durante a padronizacao.

## 12. Troubleshooting

| Sintoma | Causa provavel | Acao |
| --- | --- | --- |
| `APP_ENV obrigatorio` | variavel ausente no Portainer | configurar `APP_ENV` (`dev`/`homolog`/`prod`). |
| `APP_ENV invalido: 'local'` | `.env` local antigo | troque para `APP_ENV=dev`; `local` nao faz parte do contrato. |
| `DB_HOST ... nao permitido` | host e `db`, `mysql`, `localhost` etc. | usar o dominio do banco externo. |
| `banco externo inacessivel` | DNS/firewall/credenciais | validar DNS no container, liberar origem e conferir usuario/senha. |
| container unhealthy | `/health` com 503 | ver logs do app e a conexao com o banco. |
| 502 no NPM | alias/porta errados | confirmar `http://alocacao-<env>-web:8080` e a rede `web`. |
| assets desatualizados | build antigo | reimplantar a stack (build multi-stage). |
| permissao em `storage` | volume externo criado com owner errado | recriar o volume nomeado da stack ou corrigir ownership. |
| worker nao inicia | app ainda nao esta healthy | o worker aguarda `app` healthy; verificar logs do app. |
| `make test` falha ao criar rede | pool de sub-redes Docker esgotado | a rede de teste usa `10.250.88.0/24`; ajuste a sub-rede se conflitar no host. |
| migrations concorrentes | varias replicas `web` | `RUN_MIGRATIONS=false` nas replicas adicionais. |

Logs:

```bash
make logs
docker compose logs -f app worker
```

## 13. Validacao local

```bash
make config          # docker compose config --quiet
make prod-check      # contrato da stack
make test            # suite isolada (docker-compose.test.yml)
```

Para desenvolvimento local, aponte `DB_HOST` para o banco externo de dev
(fornecido pela infra) e use `make up`. O compose nao sobe banco local.

## 14. Limitacoes e pendencias

- Dominios reais, DNS, TLS, banco e stack no Portainer: **nao identificados**;
  dependem da infraestrutura.
- A imagem usa PHP 7.4 (fim de vida). O upgrade de PHP/Laravel e uma pendencia
  separada deste trabalho. O build usa o repositorio `archive.debian.org`
  (bullseye), necessario para essa versao; o pipeline deve ter acesso a ele.
- Os assets de front-end sao versionados em `public/`; o build de producao nao
  executa Node e nao inclui ferramentas de build de front-end na imagem final.
- A stack antiga com MySQL local foi arquivada em `docs/deploy/_legacy/` apenas
  para referencia; nao faz parte do deploy e nenhum dado foi apagado.
