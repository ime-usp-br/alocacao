# DELIBERAÇÃO DO CICLO 02 — alocacao

## 1. Resumo da Rodada (Ciclo 02)

- **Data:** 2026-12-20 13:01:43
- **Commit HEAD auditado:** 911c76d5e4ec0ca72107dc52f76a6ad80b3c9dcb
- **Total de deliberações tomadas:** 10
- **Total de diretrizes homologadas:** 9
- **Total de correções técnicas unânimes:** 0

## 2. Ata das Deliberações do Ciclo 02

### DOS-009 — Stack EOL, CVEs, dependências abandonadas e licenças

- **Natureza:** DELIBERACAO_POLITICA_NEGOCIO
- **Resolução:** DESCARTADA
- **Escolha vencedora:** [DESCARTADA] — Item descartado pelo decisor.
- **Condicionantes do decisor:** Nenhuma.
- **Vedações (opções rejeitadas):** Item DOS-009 descartado pelo decisor (sem ação de código neste ciclo); vedada qualquer implementação para este item.
- **Impacto normativo:** Nenhum.
- **Justificativa da decisão:** Item descartado pelo decisor.
- **Data e responsável:** 2026-12-20T10:58:32-03:00 — Decisor (Ciclo 02 via codar-cli)

### DOS-001 — Autenticação dos webhooks do solver (`X-Webhook-Token`) e rollout coordenado

- **Natureza:** DIRETRIZ_TECNICA_RECOMENDADA
- **Resolução:** APROVADA
- **Escolha vencedora:** Reativar validação de `X-Webhook-Token` nos três webhooks com `hash_equals`, rejeitar `401` para token ausente/inválido ou configuração vazia (fail-closed), manter envio do header em dispatch/stop/resgate e bloquear reaplicação após estado terminal.
- **Condicionantes do decisor:** Nenhuma condicionante adicional registrada na pauta; homologada em lote no Ciclo 02. A ativação da rejeição deve ser coordenada com o envio do mesmo cabeçalho pelo solver.
- **Vedações (opções rejeitadas):** Alternativa não adotada: Rollout em duas fases com janela curta de observação e log de ausências antes do bloqueio, mantendo restrição de rede/IP como mitigação; não manter validação desativada.
- **Impacto normativo:** Cria `RGN-003`, `DTC-002` e `CTN-005`.
- **Justificativa da decisão:** Homologação técnica em lote da diretriz recomendada para autenticação dos webhooks e envio coordenado do cabeçalho.
- **Data e responsável:** 2026-12-20 — Homologação em lote (Ciclo 02)

### DOS-002 — Contrato de integração com a Skuld

- **Natureza:** DIRETRIZ_TECNICA_RECOMENDADA
- **Resolução:** APROVADA
- **Escolha vencedora:** Implementar cliente Skuld com `SKULD_URL`, `SKULD_API_VERSION` (default `v1`), `SKULD_API_KEY_QUERY` via ambiente, header `X-Skuld-Api-Key` e `Accept: application/json`; validar `ano_sem` `YYYYX`; consumir `capacidade_sugerida` inteiro por chave exata `coddis|codtur`, usando `estmtr` só como baseline/diagnóstico; alinhar `alocacao:verificar` ao mesmo contrato.
- **Condicionantes do decisor:** Nenhuma condicionante adicional registrada na pauta; homologada em lote no Ciclo 02.
- **Vedações (opções rejeitadas):** Alternativa não adotada: Adicionar helper/cliente HTTP dedicado sem refatorar todos os consumidores, mantendo validação `YYYYX`, campo de demanda e chave exata no ponto único; não manter leitura de `estmtr` como demanda.
- **Impacto normativo:** Cria `RGN-004` e `CTN-002`.
- **Justificativa da decisão:** Homologação técnica em lote da diretriz recomendada para o contrato de integração com a Skuld.
- **Data e responsável:** 2026-12-20 — Homologação em lote (Ciclo 02)

### DOS-003 — Fallback local integral e turma ausente em resposta 200

- **Natureza:** DIRETRIZ_TECNICA_RECOMENDADA
- **Resolução:** APROVADA
- **Escolha vencedora:** Serviço Skuld retorna resultado tipado com estado (`ok`/`vazio`/`falha`), status HTTP/motivo; em falha total ou resposta vazia, preservar `historical_estimation_method` configurado e `estmtr` local, registrar evento com motivo sem dados sensíveis; em `200` com predições, presentes usam `capacidade_sugerida` e ausentes usam `estmtr` local bruto, em produção e comparação.
- **Condicionantes do decisor:** Nenhuma condicionante adicional registrada na pauta; homologada em lote no Ciclo 02.
- **Vedações (opções rejeitadas):** Alternativa não adotada: Retorno por exceção tipada capturada nos jobs, preservando config e registrando motivo, desde que a distinção entre vazio e falha e a regra de turma ausente permaneçam testáveis.
- **Impacto normativo:** Cria `RGN-005`, `CTN-003` e `CTN-004`.
- **Justificativa da decisão:** Homologação técnica em lote da diretriz recomendada para fallback da Skuld e tratamento de turma ausente.
- **Data e responsável:** 2026-12-20 — Homologação em lote (Ciclo 02)

### DOS-004 — Mapeamento uniforme de estados do solver, parcialidade e resgate

- **Natureza:** DIRETRIZ_TECNICA_RECOMENDADA
- **Resolução:** APROVADA
- **Escolha vencedora:** Centralizar aplicação de resultados: validar `status`, `job_id` e IDs contra semestre/dispatch/salas; `optimal`/`feasible` aplicam e concluem; `stopped` aplica parciais e sinaliza estado parcial/interrompido sem `completed` normal; `infeasible`/`error`/`SolveErrorResponse` não aplicam e registram falha; resgate trata `425` como em processamento, valida corpo e não aplica erro; progresso 100 não marca conclusão.
- **Condicionantes do decisor:** Nenhuma condicionante adicional registrada na pauta; homologada em lote no Ciclo 02.
- **Vedações (opções rejeitadas):** Alternativa não adotada: Manter ramos por controlador com um validador único compartilhado e flag `partial` explícita em cache/`SolverLog`/UI, sem perder alocações parciais nem tratar `stopped` como erro.
- **Impacto normativo:** Cria `RGN-006`, `DTC-002` e `CTN-006`.
- **Justificativa da decisão:** Homologação técnica em lote da diretriz recomendada para uniformização dos estados do solver.
- **Data e responsável:** 2026-12-20 — Homologação em lote (Ciclo 02)

### DOS-005 — Remoção de `priority_weight` e governança do payload/schema do solver

- **Natureza:** DIRETRIZ_TECNICA_RECOMENDADA
- **Resolução:** APROVADA
- **Escolha vencedora:** Remover `priority_weight` de configuração, request, UI, payload, `.env.example`, compose, docs e testes; manter `meta.version='1.1.0'`; tratar o schema do solver como contrato versionado e limitar/documentar campos extras aceitos; relatórios antigos com o campo devem abrir com tolerância somente leitura.
- **Condicionantes do decisor:** Nenhuma condicionante adicional registrada na pauta; homologada em lote no Ciclo 02.
- **Vedações (opções rejeitadas):** Alternativa não adotada: Remover imediatamente das camadas operacionais e manter compatibilidade de exibição apenas para snapshots antigos já persistidos, sem reenviar o campo ao solver.
- **Impacto normativo:** Cria `RGN-007`, `DTC-003` e `CTN-007`.
- **Justificativa da decisão:** Homologação técnica em lote da diretriz recomendada para remoção de `priority_weight` e governança do payload do solver.
- **Data e responsável:** 2026-12-20 — Homologação em lote (Ciclo 02)

### DOS-006 — Estado durável, idempotência, concorrência, fila e workers

- **Natureza:** DIRETRIZ_TECNICA_RECOMENDADA
- **Resolução:** APROVADA
- **Escolha vencedora:** Persistir estado de job/execução em tabela durável com `job_id`, status, progresso e idempotência; registrar antes do POST/outbox; centralizar escrita de `school_classes` em serviço transacional; coordenar concorrência produção×comparação; separar progresso de conclusão; alinhar `retry_after`/timeouts/`stop_grace_period` e adotar fila/worker dedicados para jobs longos; migrar cache/sessão/locks para backend compartilhado se houver réplica.
- **Condicionantes do decisor:** Nenhuma condicionante adicional registrada na pauta; homologada em lote no Ciclo 02.
- **Vedações (opções rejeitadas):** Alternativa não adotada: Serviço único de máquina de estados com locks persistidos e ampliação de TTL como mitigação, mantendo obrigatoriamente guarda atômica, registro durável de `job_id` e timeouts coerentes.
- **Impacto normativo:** Cria `RGN-008` e `CTN-009`.
- **Justificativa da decisão:** Homologação técnica em lote da diretriz recomendada para durabilidade, idempotência e concorrência das execuções assíncronas.
- **Data e responsável:** 2026-12-20 — Homologação em lote (Ciclo 02)

### DOS-007 — Defaults seguros, contrato único de variáveis e dados de referência

- **Natureza:** DIRETRIZ_TECNICA_RECOMENDADA
- **Resolução:** APROVADA
- **Escolha vencedora:** `.env.example` com defaults seguros de produção (`APP_DEBUG=false`, `RUN_SEEDERS=false`, `SESSION_SECURE_COOKIE=true`), validação de boot recusando combinações inseguras fora de `dev`, contrato único para variáveis Skuld/Salas/Urano/Replicado sem segredos, seeders idempotentes com chave natural única e fonte canônica por dado; `SALAS_FALLBACK_TO_URANO` removida ou efetivada conforme decisão de reservas.
- **Condicionantes do decisor:** Nenhuma condicionante adicional registrada na pauta; homologada em lote no Ciclo 02.
- **Vedações (opções rejeitadas):** Alternativa não adotada: Manter exemplo de dev documentado com checklist/guarda no entrypoint que exija confirmação explícita para seeders e bloqueie debug/seed em produção; separar exemplos por ambiente se a operação preferir.
- **Impacto normativo:** Cria `RGN-009`, `DTC-005` e `CTN-008`.
- **Justificativa da decisão:** Homologação técnica em lote da diretriz recomendada para defaults seguros e contrato único de variáveis.
- **Data e responsável:** 2026-12-20 — Homologação em lote (Ciclo 02)

### DOS-008 — Testes de contrato, baseline verde, paridade de ambiente e CI

- **Natureza:** DIRETRIZ_TECNICA_RECOMENDADA
- **Resolução:** APROVADA
- **Escolha vencedora:** Adicionar testes de contrato com `Http::fake` para Skuld, fallback, webhooks 401/aceite, envio de `X-Webhook-Token`, estados/`425`/erro e ausência de `priority_weight`; corrigir factories determinísticas (`RoomFactory`/seed); migrar suíte oficial de aceite para MariaDB do compose mantendo SQLite apenas em unitários puros; criar pipeline bloqueante com suíte, `composer audit`, `npm audit` e gates mínimos.
- **Condicionantes do decisor:** Nenhuma condicionante adicional registrada na pauta; homologada em lote no Ciclo 02.
- **Vedações (opções rejeitadas):** Alternativa não adotada: Iniciar pipeline mínimo (testes + audit) com SQLite corrigido e evoluir para MariaDB/lint/cobertura em etapa seguinte, desde que a suíte oficial de aceite use o SGBD alvo.
- **Impacto normativo:** Cria `RGN-011`, `DTC-004` e `CTN-011`.
- **Justificativa da decisão:** Homologação técnica em lote da diretriz recomendada para cobertura automatizada e baseline verde.
- **Data e responsável:** 2026-12-20 — Homologação em lote (Ciclo 02)

### DOS-026 — Canonização documental e contrato operacional único

- **Natureza:** DIRETRIZ_TECNICA_RECOMENDADA
- **Resolução:** APROVADA
- **Escolha vencedora:** Eleger `.env.example`/seção de ambiente como contrato único de referência e atualizar `README.md`, `docs/visao-do-sistema.md` e `docs/operacao-distribuicao-salas.md` por remissão, após fechar contrato de código; corrigir portas `8001` dev/`8015` prod, remover `API_TOKEN` do solver, documentar endpoint/header/fallback Skuld, `capacidade_sugerida`, ausência de `priority_weight` e definição única de `ALOCACAO_SOLVER_*`.
- **Condicionantes do decisor:** Nenhuma condicionante adicional registrada na pauta; homologada em lote no Ciclo 02.
- **Vedações (opções rejeitadas):** Alternativa não adotada: Manter README como guia resumido com links para o canônico e guia operacional detalhado, desde que não haja duplicação divergente de portas, tokens ou variáveis.
- **Impacto normativo:** Cria `RGN-010`, `DTC-005` e `CTN-010`.
- **Justificativa da decisão:** Homologação técnica em lote da diretriz recomendada para canonização documental e contrato operacional único.
- **Data e responsável:** 2026-12-20 — Homologação em lote (Ciclo 02)

## 3. Delta Normativo do Ciclo 02

### 3.1 Novas regras criadas neste ciclo

| ID | Tipo | Título | DOS de origem |
|---|---|---|---|
| `RGN-003` | RGN | Autenticação dos Webhooks do Solver por `X-Webhook-Token` e Envio Coordenado pelo Laravel | `DOS-001` |
| `RGN-004` | RGN | Contrato de Integração com a Skuld: Chave, `ano_sem`, `capacidade_sugerida` e Casamento Exato | `DOS-002` |
| `RGN-005` | RGN | Fallback Local Integral da Skuld e Turma Ausente em Resposta `200` | `DOS-003` |
| `RGN-006` | RGN | Mapeamento Uniforme de Estados do Solver, Parcialidade e Resgate | `DOS-004` |
| `RGN-007` | RGN | Remoção de `priority_weight` e Governança do Payload e Schema do Solver | `DOS-005` |
| `RGN-008` | RGN | Estado Durável, Idempotência e Concorrência das Execuções Assíncronas | `DOS-006` |
| `RGN-009` | RGN | Defaults Seguros de Ambiente e Contrato Único de Variáveis | `DOS-007` |
| `RGN-010` | RGN | Canonização Documental Operacional e Contrato Único de Referência | `DOS-026` |
| `RGN-011` | RGN | Cobertura Automatizada dos Critérios de Aceite e Baseline Verde | `DOS-008` |
| `DTC-002` | DTC | Centralização da Validação e Aplicação de Resultados do Solver | `DOS-004` |
| `DTC-003` | DTC | Contrato Versionado de Schema e Payload do Solver | `DOS-005` |
| `DTC-004` | DTC | Pipeline de Verificação Bloqueante e Paridade de Ambiente de Teste | `DOS-008` |
| `DTC-005` | DTC | Contrato Único de Ambiente como Fonte de Referência Operacional | `DOS-007`, `DOS-026` |
| `CTN-002` | CTN | Contrato de Chamada à Skuld, `ano_sem`, `capacidade_sugerida` e Casamento Exato | `DOS-002`, `DOS-008` |
| `CTN-003` | CTN | Fallback Local Integral em Falha Total da Skuld | `DOS-003`, `DOS-008` |
| `CTN-004` | CTN | Turma Ausente em Resposta `200` da Skuld | `DOS-003`, `DOS-008` |
| `CTN-005` | CTN | Rejeição `401` nos Webhooks e Envio de `X-Webhook-Token` ao Solver | `DOS-001`, `DOS-008` |
| `CTN-006` | CTN | Mapeamento de Estados do Solver, `425` e Payload de Erro | `DOS-004`, `DOS-008` |
| `CTN-007` | CTN | Ausência de `priority_weight` e `meta.version` do Payload | `DOS-005`, `DOS-008` |
| `CTN-008` | CTN | Defaults Seguros de Ambiente e Ausência de Segredos Versionados | `DOS-007` |
| `CTN-009` | CTN | Estado Durável, Idempotência e Concorrência Assíncronas | `DOS-006` |
| `CTN-010` | CTN | Documentação Operacional Alinhada ao Contrato Efetivo | `DOS-026` |
| `CTN-011` | CTN | Suíte Oficial de Aceite em MariaDB e Pipeline Bloqueante | `DOS-008` |

### 3.2 Regras de ciclos anteriores alteradas neste ciclo

_Nenhum item neste ciclo._

### 3.3 Regras de ciclos anteriores revogadas neste ciclo

_Nenhum item neste ciclo._

### 3.4 Riscos residuais aceitos neste ciclo

_Nenhum item neste ciclo._

## 4. Escopo Obrigatório para o Planejador Técnico (Fase 3 — Ciclo 02)

> Esta é a lista fechada de trabalho da Fase 3. O Planejador Técnico deve decompor
> cada item em etapas atômicas `ETP-xxx` e não pode ampliar o escopo por conta própria.

| DOS | Natureza | Título | RGN/DTC/CTN vinculados | Evidência / arquivo central |
|---|---|---|---|---|
| `DOS-001` | DIRETRIZ_TECNICA_RECOMENDADA | Autenticação dos webhooks do solver (`X-Webhook-Token`) e rollout coordenado (`DIR-005`, `DIR-011`) | `RGN-003`, `DTC-002`, `CTN-005` | `AllocationProgressWebhookController.php:16-18,107-116`; `AllocationResultWebhookController.php:23-25,367-376`; `ComparisonResultWebhookController.php:37-39,206-215`; `routes/api.php:24-31`; `AllocationWebhookTest.php:53-62` |
| `DOS-002` | DIRETRIZ_TECNICA_RECOMENDADA | Contrato de integração com a Skuld (`DIR-001`, `DIR-002`, `DIR-009`) | `RGN-004`, `CTN-002` | `SkuldPredictionService.php:27-45,71-82`; `config/alocacao.php:95-100`; `.env.example:200-205`; `docker-compose.yml:128-131`; `CheckAllocationConflicts.php:288-335` |
| `DOS-003` | DIRETRIZ_TECNICA_RECOMENDADA | Fallback local integral e turma ausente em resposta 200 (`DIR-003`, `DIR-004`, `DIR-010`) | `RGN-005`, `CTN-003`, `CTN-004` | `SkuldPredictionService.php:46-69`; `ProcessRoomDistribution.php:185-202`; `ProcessAlgorithmComparison.php:68,104,322-352`; `RoomAllocationPayloadBuilder.php:54-72,257-265` |
| `DOS-004` | DIRETRIZ_TECNICA_RECOMENDADA | Mapeamento uniforme de estados do solver, parcialidade e resgate (`DIR-006`, `DIR-012`) | `RGN-006`, `DTC-002`, `CTN-006` | `AllocationResultWebhookController.php:81-186`; `ComparisonResultWebhookController.php:93-180`; `RoomController.php:591-640`; `AllocationProgressWebhookController.php:88-91` |
| `DOS-005` | DIRETRIZ_TECNICA_RECOMENDADA | Remoção de `priority_weight` e governança do payload/schema do solver (`DIR-007`, `DIR-013`) | `RGN-007`, `DTC-003`, `CTN-007` | `config/alocacao.php:71`; `DistributesRoomRequest.php:79`; `resources/views/rooms/index.blade.php:281,368`; `resources/views/comparisonreports/show.blade.php:171`; `.env.example:232`; `docker-compose.yml:152`; `RoomAllocationPayloadBuilder.php:32-35,468-473`; `RoomAllocationPayloadBuilderTest.php:332,346` |
| `DOS-006` | DIRETRIZ_TECNICA_RECOMENDADA | Estado durável, idempotência, concorrência, fila e workers (`DIR-006`) | `RGN-008`, `CTN-009` | `ProcessRoomDistribution.php:108-170`; `ProcessAlgorithmComparison.php:84,264`; `AllocationResultWebhookController.php:106-176`; `config/cache.php:18`; `config/queue.php:40`; `docker/entrypoint.sh:85` |
| `DOS-007` | DIRETRIZ_TECNICA_RECOMENDADA | Defaults seguros, contrato único de variáveis e dados de referência (`DIR-001`, `DIR-008`) | `RGN-009`, `DTC-005`, `CTN-008` | `.env.example:22,24,75,242-243`; `config/database.php:66-84`; `config/salas.php:47-48`; `config/app.php:85`; `docker/entrypoint.sh`; `CourseSeeder.php:17-24`; `CourseInformation.php:31-40` |
| `DOS-008` | DIRETRIZ_TECNICA_RECOMENDADA | Testes de contrato, baseline verde, paridade de ambiente e CI (`DIR-001` a `DIR-013`) | `RGN-011`, `DTC-004`, `CTN-011` | `phpunit.xml:24`; `docker-compose.test.yml`; `tests/`; `RoomFactory.php:31-44`; `DistributionFlowTest.php:387`; `RoomAllocationPayloadBuilderTest.php:332,346`; `Makefile`; `.github/workflows` (ausente) |
| `DOS-026` | DIRETRIZ_TECNICA_RECOMENDADA | Canonização documental e contrato operacional único (`DIR-008`, `DIR-013`) | `RGN-010`, `DTC-005`, `CTN-010` | `README.md:220,254`; `docs/visao-do-sistema.md:325-332`; `docs/operacao-distribuicao-salas.md:175,234`; `.env.example:202-205`; `docker-compose.yml` |

## 5. Fora de Escopo e Vedações do Ciclo

### 5.1 Itens adiados ou descartados

- `DOS-009` — Resolução: `DESCARTADA`. Escolha vencedora: `[DESCARTADA] — Item descartado pelo decisor.` Condicionantes: Nenhuma. Vedação: item descartado pelo decisor (sem ação de código neste ciclo); vedada qualquer implementação para este item. Data e responsável: 2026-12-20T10:58:32-03:00 — Decisor (Ciclo 02 via codar-cli).
- Não há itens `ADIADA` registrados na pauta do Ciclo 02.

### 5.2 Vedações da Ata

- `DOS-001`: não manter validação desativada nos webhooks; não aceitar requisição sem token ou com token inválido; não ativar rejeição unilateral que quebre o fluxo sem a contraparte de envio do cabeçalho pelo solver.
- `DOS-002`: não manter leitura de `estmtr` como demanda predita; não normalizar `coddis`/`codtur`; não versionar segredos (`SKULD_API_KEY_QUERY`, `SKULD_API_KEY_ADMIN`, `ALOCACAO_SOLVER_API_TOKEN`).
- `DOS-003`: não forçar `historical_estimation_method='none'` em falha total da Skuld; não alterar o banco local nem sobrescrever `estmtr`; não criar fallback parcial por turma, retry automático cego para erros de negócio da Skuld ou abortar a distribuição por indisponibilidade da Skuld.
- `DOS-004`: não descartar alocações parciais de `stopped` nem transformar `stopped` em `error`; não aplicar `infeasible`, `error` ou payload `SolveErrorResponse` como sucesso; não tratar progresso `100` como conclusão.
- `DOS-005`: não reenviar `priority_weight` ao solver; não implementar `priority_weight` no solver; não ampliar o payload com campos não suportados pelo schema.
- `DOS-006`: não depender de cache de arquivo com TTL como fonte durável de roteamento ou idempotência; não manter `retry_after` e timeouts incoerentes com jobs longos.
- `DOS-007`: não versionar segredos; não adotar `APP_DEBUG=true`, `RUN_SEEDERS=true` ou `SESSION_SECURE_COOKIE=false` como defaults de produção.
- `DOS-008`: não manter a suíte oficial de aceite em SGBD distinto do alvo (MariaDB); não consagrar comportamento divergente da diretriz em testes.
- `DOS-026`: não manter duplicação divergente de portas, tokens ou variáveis; não documentar `API_TOKEN` no solver; não registrar valores secretos na documentação.
- `DOS-009`: item descartado pelo decisor; vedada qualquer implementação para este item no ciclo.

### 5.3 Normas revogadas neste ciclo

_Nenhum item neste ciclo._

### 5.4 Arquivos de governança protegidos

- `.gitignore`, `docs/auditoria/_arquivo/` e `docs/planos/` não podem ser alterados sem autorização expressa em `DOS-xxx` aprovado.
- A diretriz veda alterar `docs/NORMATIVA.md` diretamente fora do fluxo do `codar` e editar artefatos arquivados de `docs/auditoria/_arquivo/`.
- Os itens `DIR` fora do contrato descrito, as alterações no modelo de Machine Learning da Skuld, a troca da versão padrão `v1` para `v2`, a remoção da compatibilidade opcional com `v2`, a normalização de `coddis`/`codtur`, a alteração do motor matemático do solver e a implementação de `priority_weight` no solver permanecem fora de escopo.

## Rastreabilidade da Diretriz

| DIR | Status | DOS | Evidência |
|---|---|---|---|
| DIR-001 | Mapeado em itens aprovados (`INV-001` condiciona a execução de código à transição normativa) | `DOS-002`, `DOS-007`, `DOS-008` | `SkuldPredictionService.php:27-45`; `config/alocacao.php:95-100`; `.env.example:200-205`; `docker-compose.yml:128-131` |
| DIR-002 | Mapeado em itens aprovados (`INV-001` condiciona a execução de código à transição normativa) | `DOS-002`, `DOS-008` | `SkuldPredictionService.php:33,71-82` |
| DIR-003 | Mapeado em itens aprovados (`INV-001` condiciona a execução de código à transição normativa) | `DOS-003`, `DOS-008` | `ProcessRoomDistribution.php:185-202`; `ProcessAlgorithmComparison.php:322-352`; `SkuldPredictionService.php:46-69` |
| DIR-004 | Mapeado em itens aprovados (`INV-001` condiciona a execução de código à transição normativa) | `DOS-003`, `DOS-008` | `RoomAllocationPayloadBuilder.php:54-72,257-265` |
| DIR-005 | Mapeado em itens aprovados (`INV-001` condiciona a execução de código à transição normativa; coordenação com o solver) | `DOS-001`, `DOS-008` | `AllocationProgressWebhookController.php:16-18`; `AllocationResultWebhookController.php:23-25`; `ComparisonResultWebhookController.php:37-39`; `ProcessRoomDistribution.php:93-97`; `RoomController.php:507-510,581-584` |
| DIR-006 | Mapeado em itens aprovados (`INV-001` condiciona a execução de código à transição normativa) | `DOS-004`, `DOS-006`, `DOS-008` | `AllocationResultWebhookController.php:81-186`; `ComparisonResultWebhookController.php:93-180`; `RoomController.php:591-640`; `AllocationProgressWebhookController.php:88-91` |
| DIR-007 | Mapeado em itens aprovados (`INV-001` condiciona a execução de código à transição normativa) | `DOS-005`, `DOS-008` | `config/alocacao.php:71`; `DistributesRoomRequest.php:79`; `resources/views/rooms/index.blade.php:281,368`; `RoomAllocationPayloadBuilderTest.php:332,346`; `RoomAllocationPayloadBuilder.php:32-35` |
| DIR-008 | Mapeado em itens aprovados (parte documental viável após fechamento do contrato) | `DOS-026`, `DOS-007`, `DOS-005` | `README.md:220,254`; `docs/operacao-distribuicao-salas.md:175,234`; `docs/visao-do-sistema.md:325-332`; `.env.example:202-205` |
| DIR-009 | Mapeado em itens aprovados (`INV-001` condiciona a execução de código à transição normativa) | `DOS-002`, `DOS-008` | Ausência de testes de Skuld em `tests/`; `QLD-002` |
| DIR-010 | Mapeado em itens aprovados (`INV-001` condiciona a execução de código à transição normativa) | `DOS-003`, `DOS-008` | Ausência de testes de fallback; `ProcessRoomDistribution.php:191-195`; `ProcessAlgorithmComparison.php:343-352` |
| DIR-011 | Mapeado em itens aprovados (`INV-001` condiciona a execução de código à transição normativa; coordenação com o solver) | `DOS-001`, `DOS-008` | `AllocationWebhookTest.php:53-62`; `DistributionFlowTest.php:468,550,661,728` |
| DIR-012 | Mapeado em itens aprovados (`INV-001` condiciona a execução de código à transição normativa) | `DOS-004`, `DOS-008` | `ComparisonResultWebhookTest.php:128-165`; ausência de `stopped`/`425`/`SolveErrorResponse` |
| DIR-013 | Mapeado em itens aprovados (`INV-001` condiciona a execução de código à transição normativa e ao baseline verde) | `DOS-008`, `DOS-005`, `DOS-026` | `DEP-003`; referências a `priority_weight`; `CTD-001`..`CTD-005` |

## Desbloqueio de Cláusula Pétrea — INV-001

- **Autor:** ayrtondouglas (git: ayrtonnotrya)
- **Timestamp:** 2026-12-20T13:01:43-03:00
- **Justificativa:** Ciclo 02 implementa o contrato de integração Laravel-Skuld-solver definido na diretriz ativa.

## Desbloqueio de Cláusula Pétrea — RGN-001

- **Autor:** ayrtondouglas (git: ayrtonnotrya)
- **Timestamp:** 2026-12-20T13:01:43-03:00
- **Justificativa:** Ciclo 02 implementa o contrato de integração Laravel-Skuld-solver definido na diretriz ativa.
## Ajuste Normativo — DLB-005 (ETP-018)

- **Deliberação:** [C]
- **Instrução:** Formalizar em deliberacao/plano a ampliacao de etapa.alvos da ETP-018 para incluir database/factories/SchoolClassFactory.php e database/factories/SchoolTermFactory.php, ajustando o ano-base para faixa <=2038 (ex.: 2028-2037) para sanar o conflito TIMESTAMP do MariaDB; e definir que ETP-018-volta-N-testes.log e exclusivo do cmd_etapa oficial, devendo as provas complementares (unitario ExampleTest sem banco e override SQLite) serem registradas em arquivo separado ETP-018-volta-N-comandos.log referenciado no resumo do implementador.
- **Data:** 2026-12-24 08:06:17

