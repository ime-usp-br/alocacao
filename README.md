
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

O sistema utiliza a **API Salas** para gerenciamento moderno de reservas, substituindo a escrita direta no banco Urano. A configuração é realizada através de variáveis de ambiente no arquivo `.env`.

### Variáveis Obrigatórias

```bash
# URL da API Salas (produção)
SALAS_API_URL=https://salas.ime.usp.br

# Credenciais de acesso (usuário dedicado recomendado)
SALAS_API_EMAIL=seu-email@ime.usp.br
SALAS_API_PASSWORD=

# Ativação da integração (padrão false em config/salas.php:47; .env.example:160 traz false)
SALAS_USE_API=false
```

### Estratégia de Tratamento de Erros

**⚠️ Importante**: com a integração ativa (`SALAS_USE_API=true`), o sistema implementa **erro explícito** quando a API Salas está indisponível:

```bash
# Chave configurável em config/salas.php:48 (padrão true; .env.example:161 traz false)
# ProcessReservation::shouldFallbackOnError() retorna false fixo
# (app/Jobs/ProcessReservation.php:345-349) e não lê esta chave.
SALAS_FALLBACK_TO_URANO=false
```

**Comportamento:**
- ✅ **API Disponível**: Reservas processadas normalmente via API Salas (quando `SALAS_USE_API=true`)
- ❌ **API Indisponível**: Sistema informa erro explícito ao usuário e falha a operação; não há fallback automático para o Urano, pois `ProcessReservation::shouldFallbackOnError()` retorna `false` (`app/Jobs/ProcessReservation.php:345-349`), independentemente da chave `fallback_to_urano` (`config/salas.php:48`)
- 📝 **Logs**: Todos os erros são registrados para monitoramento (`log_errors` padrão `true` em `config/salas.php:160`)
- 🔔 **Notificações**: `notify_on_failure` tem padrão `false` (`config/salas.php:162`); administradores não são notificados por padrão, e o canal configurado é `log` (`config/salas.php:163`)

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

### Configuração no `.env`

```bash
# URL do microserviço Python
ALOCACAO_SOLVER_URL=http://localhost:5000

# Token compartilhado enviado no cabeçalho X-Webhook-Token pelo dispatch
# (ex.: app/Jobs/ProcessRoomDistribution.php:94); padrão vazio em .env.example:195
ALOCACAO_SOLVER_API_TOKEN=

# Timeout para requisições de dispatch ao solver (segundos)
ALOCACAO_SOLVER_TIMEOUT=60
```

> **Autenticação dos webhooks:** o token é enviado no cabeçalho `X-Webhook-Token`, mas a checagem correspondente está comentada nos três controladores (`app/Http/Controllers/AllocationProgressWebhookController.php:16-18`, `app/Http/Controllers/AllocationResultWebhookController.php:23-25`, `app/Http/Controllers/ComparisonResultWebhookController.php:37-39`) e as rotas `POST /api/webhooks/*` não exigem autenticação (`routes/api.php:24-31`).

> **Atenção:** sem o solver configurado e em execução, o botão "Distribuir Turmas" falhará com erro de conexão.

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

O solver é mantido em repositório separado. Para desenvolvimento local, você pode executá-lo via Docker (se disponível) ou Python diretamente:

```bash
# Exemplo com Docker (ajuste a imagem conforme o repositório oficial)
docker run -d -p 5000:5000 -e API_TOKEN=seu-token-seguro alocacao-solver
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
