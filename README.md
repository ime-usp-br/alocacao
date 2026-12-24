
<br />
<div align="center">
  <a href="https://monitoria.ime.usp.br">
    <img src="logo_ime_vert.jpg" alt="Logo" width="150" height="150">
  </a>

  <h3 align="center">Sistema de Alocação</h3>

</div>


## Sobre o Projeto

Sistema para distribuição das disciplinas nas salas do IME. 

A descrição consolidada do comportamento atual do sistema, com evidências de arquivo e linha e as divergências conhecidas, está em [`docs/visao-do-sistema.md`](docs/visao-do-sistema.md).

<br />

## Implementação

### Docker / Portainer (recomendado)

O deploy padronizado usa **uma única stack** (`docker-compose.yml`) para dev,
homologação e produção. O banco é **externo**, acessado por domínio, e as
diferenças entre ambientes ficam somente nas variáveis do Portainer.

O contrato completo, incluindo checklist do Portainer, NPM, banco externo,
backup/restore e troubleshooting, está em
[`docs/deploy/README.md`](docs/deploy/README.md).

Para desenvolvimento local:

    git clone https://github.com/ime-usp-br/alocacao.git
    cd alocacao
    cp .env.example .env

Ajuste o `.env` local com as variáveis do ambiente (principalmente `APP_KEY`,
`APP_URL`, `DB_HOST` com o domínio do banco externo, `DB_DATABASE`,
`DB_USERNAME`, `DB_PASSWORD`, SenhaUnica e Replicado). **Não** existe banco
MySQL/Redis dentro da stack; o banco é externo.

    make up        # sobe app + worker
    make logs      # acompanha logs
    make health    # valida /health
    make migrate   # roda migrations
    make down      # derruba a stack

O NPM encaminha `http://alocacao-<env>-web:8080` para a aplicação. A aplicação
não publica portas.

### Instalação manual (sem Docker)

Clone o repositório

    git clone https://github.com/ime-usp-br/alocacao.git

Instale as dependências

    composer install

Restaure o arquivo de configuração

    cp .env.example .env

Além de configurar o banco de dados e o serviço de e-mail, você precisara configurar <a href="https://github.com/uspdev/senhaunica-socialite">senhaunica-socialite</a>

    # SENHAUNICA-SOCIALITE ######################################
    # https://github.com/uspdev/senhaunica-socialite
    SENHAUNICA_KEY=
    SENHAUNICA_SECRET=
    SENHAUNICA_CALLBACK_ID=

    # URL do servidor oauth no ambiente de dev (default: no)
    #SENHAUNICA_DEV="https://dev.uspdigital.usp.br/wsusuario/oauth"

    # URL do servidor oauth para uso com senhaunica-faker
    #SENHAUNICA_DEV="http://127.0.0.1:3141/wsusuario/oauth"

    # Esses usuários terão privilégios especiais
    #SENHAUNICA_ADMINS=11111,22222,33333
    #SENHAUNICA_GERENTES=4444,5555,6666

    # Se os logins forem limitados a usuários cadastrados (onlyLocalUsers=true),
    # pode ser útil cadastrá-los aqui.
    #SENHAUNICA_USERS=777,888

    # Se true, os privilégios especiais serão revogados ao remover da lista (default: false)
    #SENHAUNICA_DROP_PERMISSIONS=true

    # Habilite para salvar o retorno em storage/app/debug/oauth/ (default: false)
    #SENHAUNICA_DEBUG=true

    # SENHAUNICA-SOCIALITE ######################################

Configure as variaveis do <a href="https://github.com/uspdev/replicado">replicado</a>

    REPLICADO_HOST=
    REPLICADO_PORT=
    REPLICADO_DATABASE=
    REPLICADO_USERNAME=
    REPLICADO_PASSWORD=
    REPLICADO_SYBASE=

Gere uma nova chave

    php artisan key:generate

Crie as tabelas do banco de dados

    php artisan migrate --seed

Instale o supervisor

    apt install supervisor

Copie o arquivo de configuração do supervisor, lembre-se de alterar o diretório do projeto

    cp supervisor.conf.example /etc/supervisor/conf.d/laravel-worker.conf

Indique ao supervisor que há um novo arquivo de configuração

    supervisorctl reread
    supervisorctl update

Instale os pacotes LaTeX para gerar os relatórios

    sudo apt install texlive texlive-latex-extra texlive-lang-portuguese

## Troubleshooting Docker

Consulte a seção de troubleshooting em
[`docs/deploy/README.md`](docs/deploy/README.md). Os sintomas mais comuns são:

- `APP_ENV obrigatorio`: configure `APP_ENV` no Portainer (`dev`, `homolog` ou `prod`).
  Em `.env` local antigo, troque `APP_ENV=local` por `APP_ENV=dev`.
- `DB_HOST ... nao permitido`: use o domínio do banco externo, não `db`/`mysql`.
- container `unhealthy`: veja `docker compose logs -f app worker` e valide
  `make db-check`.
- 502 no NPM: confirme o alias `alocacao-<env>-web` e a porta `8080`.

Comandos utilitários:

```bash
make logs
make ps
make health
make db-check
make shell
./docker/exec-as-www-data.sh php artisan <comando>
```

## Configuração da API Salas

O sistema utiliza a **API Salas** para gerenciamento moderno de reservas, substituindo a escrita direta no banco Urano. As variáveis de ambiente (`SALAS_API_URL`, `SALAS_API_EMAIL`, `SALAS_API_PASSWORD`, `SALAS_USE_API` e demais chaves `SALAS_*`) têm definição única em [`.env.example`](.env.example); este guia remete a esse contrato e não duplica valores.

### Estratégia de Tratamento de Erros

**⚠️ Importante**: com a integração ativa (`SALAS_USE_API=true`), o sistema implementa **erro explícito** quando a API Salas está indisponível:
- ✅ **API Disponível**: Reservas processadas normalmente via API Salas (quando `SALAS_USE_API=true`)
- ❌ **API Indisponível**: Sistema informa erro explícito ao usuário e falha a operação; não há fallback automático para o Urano, pois `ProcessReservation::shouldFallbackOnError()` retorna `false` (`app/Jobs/ProcessReservation.php:556-560`). A chave legada `SALAS_FALLBACK_TO_URANO` (e `fallback_to_urano` em `config/salas.php`) não integra o contrato ativo.
- 📝 **Logs**: Todos os erros são registrados para monitoramento (`SALAS_LOG_ERRORS`, padrão `true` em `config/salas.php:159`)
- 🔔 **Notificações**: `SALAS_NOTIFY_FAILURES` tem padrão `false` (`config/salas.php:161`); administradores não são notificados por padrão, e o canal configurado é `log` (`config/salas.php:162`)

### Configurações Avançadas

Consulte o arquivo `.env.example` para documentação detalhada de todas as configurações disponíveis:
- **Timeouts e Retry**: Configurações de resiliência
- **Rate Limiting**: Proteção contra sobrecarga
- **Cache**: Otimização de performance  
- **Circuit Breaker**: Proteção contra falhas em cascata
- **Monitoramento**: Logs e notificações

### Troubleshooting

**API Indisponível:**
- Verificar logs: `tail -f storage/logs/laravel.log | grep -i salas`
- Verificar conectividade: `curl -I https://salas.ime.usp.br`
- Validar credenciais via interface web da API Salas

**Performance:**
- Monitorar cache hit rate via logs
- Ajustar `SALAS_API_RATE_LIMIT` conforme necessário
- Verificar circuit breaker status nos logs

---

## Microserviço de Otimização (alocacao-solver)

A funcionalidade **"Distribuir Turmas"** depende de um microserviço Python separado que executa o solver de otimização matemática (OR-Tools CP-SAT).

### Configuração no `.env` e portas

O contrato único de ambiente está em [`.env.example`](.env.example): `ALOCACAO_SOLVER_URL`, `ALOCACAO_SOLVER_API_TOKEN` (vazio; nunca versionar), `ALOCACAO_SOLVER_TIMEOUT`, `ALOCACAO_SOLVER_VERIFY_SSL` e as chaves `SKULD_URL`, `SKULD_API_VERSION`, `SKULD_API_KEY_QUERY` (vazio), `SKULD_TIMEOUT` e `SKULD_VERIFY_SSL`. Este guia remete ao `.env.example` e não redefine valores.

- **Portas do solver:** `8001` em desenvolvimento e `8015` em produção (o solver fica fora do compose).
- **Saúde:** `GET {ALOCACAO_SOLVER_URL}/health` com `Accept: application/json`; HTTP 2xx e `status == "ok"`.
- **Envio:** `POST {ALOCACAO_SOLVER_URL}/api/v1/solve` com payload JSON, `Accept: application/json` e `X-Webhook-Token`; a resposta deve conter `job_id`.
- **Controle:** `POST {ALOCACAO_SOLVER_URL}/api/v1/jobs/{job_id}/stop` e `GET {ALOCACAO_SOLVER_URL}/api/v1/jobs/{job_id}/result`, ambos com `Accept: application/json` e `X-Webhook-Token`.
- **Payload:** schema `1.1.0` com lista fechada de chaves em `config`; o contrato não inclui `priority_weight` (nem a variável legada `ROOM_ALLOCATION_PRIORITY_WEIGHT`).
- **Estado durável:** o ciclo de vida (`pending`, `solving`, `partial`, `completed`, `error`, `cancelled`, `timeout`) é persistido na tabela `solver_job_states` por `job_id`/`idempotency_key`, com reserva serializada e bloqueio de execuções concorrentes do mesmo semestre.
- **Estados do resultado:** `optimal` e `feasible` concluem; `stopped` registra resultado parcial preservando alocações; `infeasible`, `error` e `SolveErrorResponse` falham sem aplicar alocações como sucesso; `GET .../result` retorna HTTP `425` enquanto o job ainda está em processamento.

> **Autenticação dos webhooks:** o mesmo `ALOCACAO_SOLVER_API_TOKEN` é enviado no cabeçalho `X-Webhook-Token` nas requisições ao solver e exigido nos callbacks `POST /api/webhooks/allocation-progress`, `POST /api/webhooks/allocation-result` e `POST /api/webhooks/comparison-result`; token ausente ou divergente resulta em HTTP `401` (`app/Services/SolverResultService.php:26-41`). O solver não utiliza a variável `API_TOKEN`.

> **Atenção:** sem o solver configurado e em execução, o botão "Distribuir Turmas" falhará com erro de conexão.

### Skuld (predição de demanda)

O contrato da Skuld está definido em `.env.example` (`SKULD_URL`, `SKULD_API_VERSION=v1`, `SKULD_API_KEY_QUERY` vazio, `SKULD_TIMEOUT`, `SKULD_VERIFY_SSL`).

- **Endpoint:** `GET {SKULD_URL}/api/{SKULD_API_VERSION}/predict?ano_sem=YYYYX` (`ano_sem` no formato `YYYY` + período `1`/`2`), com `Accept: application/json` e `X-Skuld-Api-Key: <SKULD_API_KEY_QUERY>`.
- **Mapeamento:** usa `capacidade_sugerida` como demanda, associada pela chave exata `coddis|codtur` (sem normalização); `estmtr` retornado pela Skuld serve apenas como baseline/diagnóstico.
- **Fallback local:** erro HTTP, falha de rede ou resposta `200` vazia mantêm integralmente o `historical_estimation_method` configurado e o `estmtr` local, sem forçar `none`.
- **Turma ausente em resposta `200`:** em produção e na comparação, usa o `estmtr` local bruto (sem estimativa histórica).
- **Sem mutação local:** a previsão substitui a demanda apenas no payload do solver e nunca grava `estmtr` no banco local.

### Pesos de penalidade (calibrados via Machine Learning)

Os valores padrão das penalidades usadas pelo solver estão definidos em `config/alocacao.php` (bloco `room_allocation`). Esses valores foram calibrados automaticamente com **Optuna** a partir de dados históricos reais do IME e publicados na issue [#69](https://github.com/ime-usp-br/alocacao/issues/69).

A hierarquia de prioridade resultante é (do maior peso para o menor):

1. **Não alocar turmas** (`unassigned_penalty` = `1745715.0`) — peso mais alto.
2. **Dividir a mesma turma** em várias salas (`split_class_penalty` = `97780.0`).
3. **Dividir turmas do mesmo coorte** (`split_cohort_penalty` = `9635.0`).
4. **Claustrofobia** (sala com capacidade bem menor que a demanda) (`claustrophobia_penalty` = `7.0`).
5. **Desperdício** de vagas (`waste_penalty` = `1.0`) — peso mais baixo.

> **Cuidado:** embora seja possível sobrescrever esses valores via `.env` (variáveis `ROOM_ALLOCATION_*_PENALTY`), alterações manuais podem quebrar a hierarquia de prioridades e prejudicar a qualidade da alocação. Recomenda-se manter os defaults calibrados, a menos que haja uma nova rodada de otimização com dados atualizados.

### Subindo o solver localmente

O solver é mantido em repositório separado. Para desenvolvimento local, use a porta `8001` (em produção, `8015`) e o token compartilhado configurado no `.env` deste sistema (`ALOCACAO_SOLVER_API_TOKEN`), sem a variável `API_TOKEN`:

```bash
# Exemplo com Docker (ajuste a imagem conforme o repositório oficial)
docker run -d -p 8001:8001 alocacao-solver
```

Consulte a documentação do repositório `alocacao-solver` para instruções detalhadas de instalação, dependências Python e variáveis de ambiente.

---

### `APP_URL` no deploy

Cada ambiente deve usar a URL pública do seu Proxy Host no NPM:

```bash
# dev
APP_URL=https://dev.<dominio>

# homologacao
APP_URL=https://homolog.<dominio>

# producao
APP_URL=https://<dominio>
```

Sem a URL correta, redirecionamentos do Laravel (ex.: após login) e geração de
URLs absolutas falharão. A aplicação não publica portas no host.
