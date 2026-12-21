# PARECER DO GATE DE PLANEJAMENTO — CICLO 02

- **Ciclo:** 02
- **Data:** 2026-12-21 10:50:15
- **Plano auditado:** `docs/auditoria/consolidado/plano-implementacao-ciclo-02.md`
- **Exigências:** `docs/auditoria/consolidado/exigencias-plano-ciclo-02.md`
- **Volta:** 0

## 1. Lista Fechada de Julgamento

- PLN-001: CUMPRIDO
- PLN-002: CUMPRIDO
- PLN-003: CUMPRIDO
- PLN-004: CUMPRIDO
- PLN-005: CUMPRIDO
- PLN-006: CUMPRIDO
- PLN-007: CUMPRIDO
- PLN-008: CUMPRIDO
- PLN-009: CUMPRIDO
- PLN-010: CUMPRIDO

## 2. Justificativa por Item

### PLN-001

- **Critério de Baixa:** O texto de ETP-004 (ou da Seção 5) contém mecanismo verificável de coordenação (flag, versão mínima do solver ou pré-condição de deploy citando `PND-003`), sem rejeição incondicional ativa em ambiente sem contraparte confirmada e sem reintroduzir a alternativa vedada.
- **Evidência no plano revisado:** `ETP-004` — "**Gate de rollout coordenado:** a rejeição `401` implementada neste commit só pode ser ativada em ambiente operacional após a confirmação documentada `PND-003` de que a versão do solver implantada envia `X-Webhook-Token` nos três callbacks (...); o deploy é solver-primeiro e bloqueado enquanto `PND-003` não confirmar o envio pelo solver, sem adotar a janela de observação em duas fases vedada na Ata de `DOS-001`". Reforçado no critério de aceite ("o código permanece fail-closed e só entra em vigor em produção após a confirmação de `PND-003`") e na Seção 5, item `ETP-004` ("gate de deploy solver-primeiro condicionado a `PND-003`, sem janela de observação em duas fases"). Há pré-condição objetiva de ordem de deploy citando `PND-003`; a alternativa vedada não foi reintroduzida.
- **Resultado:** `CUMPRIDO`

### PLN-002

- **Critério de Baixa:** Existe etapa com alvos e critérios para fila/worker dedicados e para os jobs de importação/reserva (com `DIR-006` e matriz/grafo atualizados), ou o plano não afirma mais `RGN-008` como atendida e registra o veto/conflito expresso.
- **Evidência no plano revisado:** `ETP-021` — "feat(fila): dedicar worker e fila longa para jobs longos" (declara `DIR-006`, `DOS-006`, `RGN-008`, `CTN-009`; alvos `docker/entrypoint.sh`, `docker-compose.yml`, `ProcessRoomDistribution`, `ProcessAlgorithmComparison`, `ProcessLegacyRoomDistribution`; critério verificável com serviço `worker-long`, fila `long`, coerência `timeout=900`/`retry_after=1000`/`stop_grace_period=120s` e teste `tests/Feature/QueueWorkerContractTest.php`). `ETP-022` — "feat(jobs): persistir estado de importacao e reserva" (declara `DIR-006`, `DOS-006`, `RGN-008`, `CTN-009`; alvos `ProcessImportSchoolClasses`, `ProcessReservation`, `SchoolClassController::import`, `RoomController::reservation`; critérios de reserva pré-dispatch, retry, bloqueio de duplicata, liberação pós-terminal, reconciliação de órfão e `failed()`; teste `tests/Feature/ImportReservationJobStateTest.php`). Matriz de cobertura atualizada (`DOS-006` → ETP-009/ETP-010/ETP-021/ETP-022; `DIR-006` → ETP-005/ETP-009/ETP-010/ETP-015/ETP-021/ETP-022) e grafo com `ETP-010→ETP-021`, `ETP-011→ETP-021`, `ETP-021→ETP-022`, `ETP-021→ETP-018`, `ETP-022→ETP-018`. O Fora de Escopo de `ETP-010` deixou de vedar o comportamento e passou a remeter fila/worker a `ETP-021` e importação/reserva a `ETP-022`. A afirmação de `RGN-008` como atendida está agora materialmente sustentada por etapas próprias.
- **Resultado:** `CUMPRIDO`

### PLN-003

- **Critério de Baixa:** A seção "Dependências (Depende de)" de ETP-015 inclui `ETP-010` e o Mermaid da Seção 4 contém a aresta correspondente, garantindo execução da suíte consolidada somente após ETP-010.
- **Evidência no plano revisado:** `ETP-015` — "Dependências (Depende de): `ETP-005`, `ETP-014`, `ETP-009`, `ETP-010`". Seção 4 (linha do Mermaid): `ETP010[ETP-010] --> ETP015[ETP-015]` presente, além de `ETP009 --> ETP015`. A cadeia de dependências cobre o wiring de `SchoolClassAllocationWriter::apply` (introduzido em `ETP-009`/`ETP-010`), e os critérios de aceite de `ETP-015` referenciam apenas símbolos já wired nessa cadeia.
- **Resultado:** `CUMPRIDO`

### PLN-004

- **Critério de Baixa:** O plano declara textualmente, em ETP-004/ETP-005 (ou no reposicionamento de ETP-014/ETP-015), os testes existentes ajustados no mesmo commit da mudança de comportamento, mantendo a suíte verde ao final de cada lote.
- **Evidência no plano revisado:** `ETP-004` — arquivos a alterar incluem `tests/Feature/AllocationWebhookTest.php` e `tests/Feature/DistributionFlowTest.php`; critério: "`AllocationWebhookTest::progress_webhook_rejects_invalid_token` (linha 53) ajustado de `404` para `401`" e os POSTs de webhook de `DistributionFlowTest` (linhas 468, 550, 661, 728) "passando a enviar `X-Webhook-Token` (...) sem afrouxar asserções de domínio" — no mesmo commit da mudança de comportamento. `ETP-005` — "`tests/Feature/DistributionFlowTest.php` tem o fixture de `status` da linha 387 alinhado de `success` para `optimal` no mesmo commit, sem remover ou afrouxar a asserção". `ETP-010` exige alinhamento mínimo de fixtures "no mesmo commit, mantendo todas as asserções existentes". Seção 5 de ETP-004/ETP-005 reitera os ajustes no mesmo commit. Os comandos "após o lote completo" deixaram de referenciar suíte sabidamente vermelha.
- **Resultado:** `CUMPRIDO`

### PLN-005

- **Critério de Baixa:** Executados no commit de cada etapa, os comandos de ETP-009/ETP-010 não citam arquivos criados por etapa posterior e a exigência de MariaDB está alocada na etapa em que a paridade já está aplicada.
- **Evidência no plano revisado:** `ETP-009` — comando exato referencia apenas `tests/Feature/SolverJobStatePersistenceTest.php` (criado na própria etapa); nenhuma citação a `tests/Feature/SolverResultStateTest.php`; texto: "a prova de aplicação da migração no MariaDB fica consolidada em `ETP-018`, quando o override SQLite de `phpunit.xml` já foi removido" (reforçada na Seção 5: "a prova de migracao em MariaDB fica para `ETP-018`"). `ETP-010` — comando referencia `tests/Feature/SolverJobStateFlowTest.php` (novo na própria etapa), `ProcessAlgorithmComparisonTest.php`, `ProcessRoomDistributionTest.php`, `AllocationWebhookTest.php`, `ComparisonResultWebhookTest.php`, `RoomControllerTest.php` e `DistributionFlowTest.php` — todos pré-existentes ou criados na própria etapa. Nenhuma referência a artefatos de ETP-015.
- **Resultado:** `CUMPRIDO`

### PLN-006

- **Critério de Baixa:** Alguma `ETP-xxx` lista os arquivos de teste de fluxo de jobs em seus alvos e os inclui no comando de verificação, cobrindo: estado persistido antes do POST, `job_id` recuperável sem cache, bloqueio de execução simultânea por semestre, não reenvio na repetição da chave e liberação pós-terminal.
- **Evidência no plano revisado:** `ETP-010` — "Arquivos a alterar" lista `tests/Feature/ProcessAlgorithmComparisonTest.php` e `tests/Unit/ProcessRoomDistributionTest.php`; "Arquivos a criar" lista `tests/Feature/SolverJobStateFlowTest.php` (arquivo novo para guarda de concorrência/idempotência); todos constam do comando de verificação exato. O critério declara que esses testes "comprovam registro pré-POST, recuperação sem cache, retry/reexecução/unicidade da chave, primitiva de lock com duas requisições simultâneas de dispatch gerando exatamente um `POST /api/v1/solve`, reconciliação de estado órfão (...) e rollback conjunto", e o critério de comportamento cobre "Uma execução ativa não terminal no mesmo `school_term_id` (...) impede novo dispatch/POST" e "nova execução após estado terminal (...) gera novo `dispatch_uuid`, só é permitida quando não há estado ativo não terminal". `ETP-022` acrescenta `tests/Feature/ImportReservationJobStateTest.php` para liberação pós-terminal de importação/reserva. Os cinco pontos exigidos estão cobertos.
- **Resultado:** `CUMPRIDO`

### PLN-007

- **Critério de Baixa:** O texto de ETP-009/ETP-010 contém "`job_id` nullable com unicidade que admite nulos" e fórmula/semântica não ambígua da `idempotency_key` para retry e reexecução pós-terminal.
- **Evidência no plano revisado:** `ETP-009` — texto literal: "a migração cria e remove de forma reversível a tabela `solver_job_states` com `job_id` nullable com unicidade que admite nulos (string `nullable`, constraint única que admite múltiplos `NULL` conforme semântica MariaDB/MySQL e SQLite...)", coerente com a reserva pré-POST de `ETP-010` ("`job_id` nulo" antes do POST). Fórmulas: "distribuição `distribution:{school_term_id}:{dispatch_uuid}`, comparação `comparison-report:{report_id}`, importação `import-school-classes:{school_term_id}:{dispatch_uuid}` e reserva `reservation:{school_term_id}:{dispatch_uuid}`". As três situações estão definidas: "`dispatch_uuid` é gerado no dispatch e preservado no payload do job para reutilização em retry do mesmo job (`tries=3`); repetição da mesma chave encontra o registro existente sem novo INSERT e sem reenviar o POST; nova execução após estado terminal (...) gera novo `dispatch_uuid` e não viola a unicidade, mantendo o registro terminal histórico". `ETP-010` repete a semântica no critério de aceite.
- **Resultado:** `CUMPRIDO`

### PLN-008

- **Critério de Baixa:** O texto de ETP-009/ETP-010 declara o commit pré-POST e o commit atômico conjunto de writer+estado+`SolverLog`, e a etapa de testes correspondente inclui cenário de falha entre a escrita de alocações e o update de estado provando rollback conjunto.
- **Evidência no plano revisado:** `ETP-010` — (a) "a transação de reserva faz commit antes de qualquer chamada de rede" / "faz commit antes do `POST /api/v1/solve`"; (b) "nenhuma chamada HTTP ocorre dentro de transação com lock"; (c) "após resposta `2xx` com `job_id`, atualiza o estado (...) em transação curta separada" e "marca `error` com `finished_at` em transação curta antes da exceção"; (d) "a aplicação de alocações, a transição do `SolverJobState` para estado terminal e o update de `SolverLog` ocorrem em uma única transação de banco, de modo que falha entre a escrita de alocações e o update de estado reverte tudo e impede alocações aplicadas sem estado terminal ou reaplicação por webhook tardio/resgate", com `SchoolClassAllocationWriter::apply` "aninhando via savepoint quando já há transação externa" (savepoint declarado também em `ETP-009`). Prova de teste: `ETP-010` inclui em `SolverJobStateFlowTest` "rollback conjunto em cenário de falha entre `SchoolClassAllocationWriter::apply` e o update de estado"; `ETP-015` inclui em `SolverResultStateTest` "cenário de falha entre a escrita de alocações e o update do estado provando rollback conjunto da transação".
- **Resultado:** `CUMPRIDO`

### PLN-009

- **Critério de Baixa:** O texto de ETP-010 especifica a primitiva de lock e a regra de detecção/conversão de estado órfão, e há teste provando que duas requisições simultâneas de dispatch geram exatamente um `POST /api/v1/solve` e que um estado órfão não bloqueia o semestre permanentemente.
- **Evidência no plano revisado:** `ETP-010` — primitiva nomeada: "`JobExecutionGuard::reserve` usa `SELECT ... FOR UPDATE` na linha de `school_terms` antes do check-then-insert" (serialização na linha de `SchoolTerm` via `lockForUpdate` em transação curta). Reconciliação: "estado não terminal abandonado por crash/kill do worker com `started_at`/`created_at` anterior a `1120s` (`retry_after=1000s` + `stop_grace_period=120s`) é reconciliado pelo guarda para `timeout` com `finished_at` antes de liberar nova execução; `failed()` dos jobs marca `error`/`finished_at`". Testes: `SolverJobStateFlowTest` "comprova (...) primitiva de lock com duas requisições simultâneas de dispatch gerando exatamente um `POST /api/v1/solve`, reconciliação de estado órfão mais antigo que `1120s` sem bloquear o semestre" (também em `ETP-009` para a base isolada).
- **Resultado:** `CUMPRIDO`

### PLN-010

- **Critério de Baixa:** Os critérios de aceite de ETP-020 (ou ETP-012) mencionam `DATABASE_URL_URANO`/`DB_*_URANO` como variáveis obrigatórias de `.env.example`/`docker-compose.yml` sem valor secreto.
- **Evidência no plano revisado:** `ETP-020` — "Arquivos a alterar" passou a incluir `.env.example` e `docker-compose.yml`; critério de aceite: ".env.example (...) declara como variáveis obrigatórias do contrato `DATABASE_URL_URANO=`, `DB_CONNECTION_URANO=mysql`, `DB_HOST_URANO=`, `DB_PORT_URANO=3306`, `DB_DATABASE_URANO=`, `DB_USERNAME_URANO=`, `DB_PASSWORD_URANO=` e `DB_SOCKET_URANO=` vazios/sem segredo" e "`docker-compose.yml` repassa `SKULD_*`, `ALOCACAO_SOLVER_*` e `DATABASE_URL_URANO`/`DB_*_URANO` a `app` e `worker` (...) sem segredo". Busca textual (`rg -n`) no comando de verificação confina essas variáveis a `.env.example`/`docker-compose.yml` com remissão documental. Seção 5, item `ETP-020`: "incluem o contrato Urano `DATABASE_URL_URANO`/`DB_*_URANO` em `.env.example` e `docker-compose.yml`". O contrato único de `RGN-009`/`DTC-005` para Skuld, Salas, Urano e Replicado ficou completo.
- **Resultado:** `CUMPRIDO`

## 3. Observações

- Não foi detectada violação flagrante da `NORMATIVA.md` introduzida pela correção: nenhum `ETP-xxx` planeja implementação de `DOS-009` (descartado; `ETP-019` declara remediar vulnerabilidades preexistentes como fora de escopo e mantém os gates de auditoria exigidos por `DOS-008`/`RGN-011`); todas as regras criadas no ciclo (`RGN-003`–`RGN-011`, `DTC-002`–`DTC-005`, `CTN-002`–`CTN-011`, `INV-001`/`RGN-001`) estão mapeadas em etapas; nenhuma norma `Revogada` é tratada como ativa (não há revogações no delta); os arquivos protegidos `.gitignore`, `docs/auditoria/_arquivo/` e `docs/planos/` aparecem apenas em cláusulas de vedação de cada etapa, nunca como alvos; a alternativa vedada de `DOS-001` (janela de observação em duas fases) segue explicitamente afastada.
- Observação (não bloqueante): o gate de `PLN-001` foi implementado como pré-condição de ordem de deploy (solver-primeiro condicionado a `PND-003`) e não como flag de configuração; o critério de baixa admite expressamente essa forma, mas a ativação segura depende de disciplina operacional documentada, não de chave de configuração que permita desligar o `401` mecanicamente.
- Observação (não bloqueante): `ETP-021` registra a premissa de escopo "a stack opera sem réplica de web/worker", condicionando a cláusula final de `RGN-008` (backend compartilhado "quando houver réplica") a situação não acionada no ciclo; a premissa está declarada textualmente, não omitida.
- Observação (não bloqueante): notas não bloqueantes da ficha de exigências foram absorvidas na revisão — referência corrigida `docker/entrypoint.sh:65` na matriz `DOS-006`, `ETP-020` passou a depender de `ETP-009`/`ETP-019`, e a Seção 5 registrou a ressalva de rollback com `solver_job_states` sem estados não terminais; o gate `--min-coverage=80` de `ETP-019` permanece com default 80 sem medição prévia na baseline registrada no critério (era nota não bloqueante R3-008, sem efeito sobre a lista fechada).
- Nenhum `PLN-xxx` novo foi criado nesta validação; a lista julgada é exatamente a lista fechada.

## 4. Veredito

STATUS_GATE: APROVADO
