# ESPECIFICAÇÃO NORMATIVA VIGENTE — alocacao

## Cabeçalho de Vigência

- **Último ciclo consolidado:** Ciclo 02
- **Data de consolidação:** 2026-12-20 13:01:43
- **Deliberação de origem deste ciclo:** `docs/auditoria/consolidado/deliberacao-ciclo-02.md`
- **Escopo da reforma deste ciclo:** 9 itens `DOS-xxx` homologados (`DOS-001`, `DOS-002`, `DOS-003`, `DOS-004`, `DOS-005`, `DOS-006`, `DOS-007`, `DOS-008`, `DOS-026`) para formalizar o contrato de integração do Laravel com a Skuld API e o `alocacao-solver` e os critérios de aceite vinculados a `DIR-001` a `DIR-013`.
- **Regras ativas:** 1 `INV`, 11 `RGN`, 5 `DTC`, 11 `CTN` e 2 `RRS`

## 1. Invariantes Canônicas Globais (`INV-001` a `INV-001`)

### INV-001 — Preservação Integral do Comportamento Executável na Rodada Documental

- **Cláusula Pétrea:** Sim
- **Vigência:** Ativa (Criada no Ciclo 01)
- **Enunciado normativo:** ENQUANTO vigorar o escopo exclusivamente documental de retrato do estado atual do sistema, O SISTEMA NÃO DEVE sofrer modificações em código-fonte, arquivos de configuração, migrações de banco de dados, semeadores, rotas, modelos de visualização ou suíte de testes automatizados, restringindo-se todas as intervenções à produção e à retificação de artefatos documentais descritivos.
- **Gatilhos e pré-condições:** ENQUANTO vigorar o escopo exclusivamente documental de retrato do estado atual do sistema.
- **Comportamento obrigatório:** Restringir todas as intervenções à produção e à retificação de artefatos documentais descritivos.
- **Vedações:** É vedada toda modificação em código-fonte, arquivos de configuração, migrações de banco de dados, semeadores, rotas, modelos de visualização ou suíte de testes automatizados.
- **DOS de origem:** `DOS-028`
- **Arquivos/componentes afetados:** Todo o repositório do projeto, restrito a artefatos documentais descritivos.

## 2. Regras Normativas Vigentes (`RGN-001` a `RGN-011`)

### RGN-001 — Prevalência do Código-Fonte Vigente e Evidência Rastreável na Documentação

- **Cláusula Pétrea:** Sim
- **Vigência:** Ativa (Criada no Ciclo 01)
- **Enunciado normativo:** QUANDO houver divergência entre a documentação preexistente e o comportamento efetivamente executado pelo código-fonte vigente, O SISTEMA DEVE ter sua documentação retificada para refletir fielmente o comportamento observado no código, acompanhada de referência exata de arquivo e linha e de marcação explícita de confirmação pendente para todo aspecto que dependa de ambiente externo não verificável estaticamente.
- **Gatilhos e pré-condições:** QUANDO houver divergência entre a documentação preexistente e o comportamento efetivamente executado pelo código-fonte vigente.
- **Comportamento obrigatório:** Retificar a documentação para refletir fielmente o comportamento observado no código, com referência exata de arquivo e linha e marcação explícita de confirmação pendente para todo aspecto que dependa de ambiente externo não verificável estaticamente.
- **Vedações:** Nenhuma vedação adicional registrada além do disposto no enunciado.
- **DOS de origem:** `DOS-028`
- **Arquivos/componentes afetados:** Artefatos documentais do repositório.

### RGN-002 — Segregação Descritiva das Divergências Conhecidas e Decisões Pendentes

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 01)
- **Enunciado normativo:** QUANDO forem constatados defeitos, comportamentos contraditórios, rotas inalcançáveis, métodos ausentes, parâmetros de configuração ignorados ou diferenças entre ambientes no estado atual, O SISTEMA DEVE tê-los catalogados em seção apartada de divergências conhecidas no documento canônico de visão do sistema, relatando estritamente o comportamento executado hoje sem prescrever correções, melhorias ou regras futuras.
- **Gatilhos e pré-condições:** QUANDO forem constatados defeitos, comportamentos contraditórios, rotas inalcançáveis, métodos ausentes, parâmetros de configuração ignorados ou diferenças entre ambientes no estado atual.
- **Comportamento obrigatório:** Catalogar os itens em seção apartada de divergências conhecidas no documento canônico de visão do sistema, relatando estritamente o comportamento executado hoje.
- **Vedações:** É vedado prescrever correções, melhorias ou regras futuras nessa seção descritiva.
- **DOS de origem:** `DOS-028`
- **Arquivos/componentes afetados:** Documento canônico de visão do sistema (`docs/visao-do-sistema.md`).

### RGN-003 — Autenticação dos Webhooks do Solver por `X-Webhook-Token` e Envio Coordenado pelo Laravel

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 02)
- **Enunciado normativo:** QUANDO uma requisição alcançar os endpoints de webhook `allocation-progress`, `allocation-result` ou `comparison-result`, O SISTEMA DEVE reativar a validação do cabeçalho `X-Webhook-Token` recebido do solver por comparação sensível ao tempo (`hash_equals`), rejeitando com HTTP `401` requisições sem token, com token inválido ou quando a configuração do token estiver vazia (fail-closed), aceitando apenas o token compartilhado configurado; O SISTEMA DEVE manter o envio do mesmo cabeçalho `X-Webhook-Token` (`ALOCACAO_SOLVER_API_TOKEN`) pelo Laravel nas chamadas de dispatch, stop e resgate ao solver; O SISTEMA DEVE bloquear a reaplicação de resultado após estado terminal.
- **Gatilhos e pré-condições:** Recebimento de requisição nos três controladores de webhook do solver e execução das chamadas do Laravel ao solver em dispatch, stop e resgate.
- **Comportamento obrigatório:** Validar o token recebido com rejeição `401` para ausência, invalidez ou configuração vazia; aceitar somente o token compartilhado configurado; enviar o cabeçalho `X-Webhook-Token` nas chamadas de dispatch, stop e resgate; impedir reaplicação após estado terminal; coordenar a ativação da rejeição com o envio do cabeçalho pelo solver.
- **Vedações:** É vedado manter a validação desativada nos webhooks; é vedado aceitar requisição sem token ou com token inválido; é vedada a ativação de rejeição unilateral que quebre o fluxo sem a contraparte de envio do cabeçalho pelo solver.
- **DOS de origem:** `DOS-001`
- **Arquivos/componentes afetados:** `AllocationProgressWebhookController`, `AllocationResultWebhookController`, `ComparisonResultWebhookController`, `routes/api.php`, `app/Http/Kernel.php`, `ProcessRoomDistribution`, `ProcessAlgorithmComparison`, `RoomController`, `SolverLog`, testes de webhook e documentação de ambiente.

### RGN-004 — Contrato de Integração com a Skuld: Chave, `ano_sem`, `capacidade_sugerida` e Casamento Exato

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 02)
- **Enunciado normativo:** QUANDO o cliente da Skuld executar uma predição, O SISTEMA DEVE ler `SKULD_URL`, `SKULD_API_VERSION` (valor padrão `v1`) e `SKULD_API_KEY_QUERY` da configuração e do ambiente, enviar `Accept: application/json` e `X-Skuld-Api-Key` com a chave de consulta em `GET {url}/api/{version}/predict?ano_sem=YYYYX`, validar o parâmetro `ano_sem` no formato `YYYYX` com `X` em `{1,2}` antes da chamada, consumir `capacidade_sugerida` inteiro como demanda predita por turma mapeada pela chave exata `coddis|codtur` sem normalização e utilizar `estmtr` da Skuld apenas como baseline/diagnóstico; o comando `alocacao:verificar` deve permanecer alinhado ao mesmo contrato; `.env.example` e o mapa de ambiente do `docker-compose.yml` devem documentar e repassar essas variáveis sem valores secretos versionados.
- **Gatilhos e pré-condições:** Execução de predição contra a Skuld e execução do comando `alocacao:verificar`; configuração de ambiente e compose.
- **Comportamento obrigatório:** Ler URL, versão e chave de consulta da configuração/ambiente; enviar `Accept` e `X-Skuld-Api-Key`; validar `ano_sem` como `YYYYX` com `X` em `{1,2}`; mapear pela chave exata `coddis|codtur`; consumir `capacidade_sugerida` inteiro como demanda; usar `estmtr` apenas como baseline/diagnóstico; documentar e repassar as variáveis sem segredos.
- **Vedações:** É vedado consumir `estmtr` como demanda predita; é vedada a normalização de `coddis`/`codtur`; é vedado versionar valores secretos de `SKULD_API_KEY_QUERY`, `SKULD_API_KEY_ADMIN` ou `ALOCACAO_SOLVER_API_TOKEN`.
- **DOS de origem:** `DOS-002`
- **Arquivos/componentes afetados:** `SkuldPredictionService`, `config/alocacao.php`, `.env.example`, `docker-compose.yml`, `CheckAllocationConflicts`, `RoomAllocationPayloadBuilder`, `alocacao:verificar`.

### RGN-005 — Fallback Local Integral da Skuld e Turma Ausente em Resposta `200`

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 02)
- **Enunciado normativo:** QUANDO a chamada à Skuld falhar integralmente por erro HTTP, exceção de rede ou resposta vazia, O SISTEMA DEVE adotar fallback local integral, comportando-se como se a previsão não estivesse ativa, preservando o método de estimativa histórica configurado pelo operador e o `estmtr` local, sem forçar `historical_estimation_method='none'`, e registrar evento com o status HTTP ou motivo da falha sem dados sensíveis; QUANDO a Skuld responder HTTP `200` com predições e uma turma específica não estiver presente em `predicoes`, O SISTEMA DEVE usar o `estmtr` local bruto dessa turma, sem aplicação de estimativa histórica, enquanto as turmas presentes usam `capacidade_sugerida`, aplicando a mesma regra no fluxo de produção e no fluxo de comparação de algoritmos.
- **Gatilhos e pré-condições:** Falha HTTP, exceção de rede ou resposta vazia da Skuld; resposta HTTP `200` com predições contendo turma ausente em `predicoes`.
- **Comportamento obrigatório:** Preservar a configuração de estimativa histórica e o `estmtr` local em falha total; registrar o motivo/status da falha; em resposta `200`, usar `capacidade_sugerida` para turmas presentes e `estmtr` local bruto para turma ausente, em produção e em comparação.
- **Vedações:** É vedado forçar `historical_estimation_method='none'` em falha da Skuld; é vedado alterar o banco local ou sobrescrever `estmtr` (a substituição é apenas no payload do solver); é vedado criar fallback parcial por turma, retry automático cego para erros de negócio da Skuld ou abortar a distribuição por indisponibilidade da Skuld.
- **DOS de origem:** `DOS-003`
- **Arquivos/componentes afetados:** `SkuldPredictionService`, `ProcessRoomDistribution`, `ProcessAlgorithmComparison`, `RoomAllocationPayloadBuilder`, `SolverLog`.

### RGN-006 — Mapeamento Uniforme de Estados do Solver, Parcialidade e Resgate

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 02)
- **Enunciado normativo:** QUANDO o Laravel receber ou resgatar resultado de job do solver, O SISTEMA DEVE validar `status`, `job_id` e IDs contra semestre, dispatch e salas; aplicar as alocações e concluir para `optimal` e `feasible`; aplicar as alocações parciais existentes e registrar/sinalizar a distribuição como parcial/interrompida, sem apresentá-la como concluída normal, para `stopped`; registrar falha sem aplicar alocações para `infeasible`, `error` ou payload `SolveErrorResponse`; tratar HTTP `425` no resgate por `/api/v1/jobs/{job_id}/result` como processamento ainda em andamento; e não marcar conclusão apenas por progresso `100`.
- **Gatilhos e pré-condições:** Recebimento de webhook de resultado/progresso e resgate de resultado por `/api/v1/jobs/{job_id}/result`.
- **Comportamento obrigatório:** Validar status, job_id e IDs; concluir apenas `optimal`/`feasible`; preservar e sinalizar parciais em `stopped`; registrar falha sem aplicar em `infeasible`/`error`/`SolveErrorResponse`; tratar `425` como em processamento; não concluir por progresso `100`.
- **Vedações:** É vedado descartar as alocações parciais de `stopped` ou transformar `stopped` em `error`; é vedado aplicar `infeasible`, `error` ou payload de erro como sucesso; é vedado tratar progresso `100` como conclusão.
- **DOS de origem:** `DOS-004`
- **Arquivos/componentes afetados:** `AllocationResultWebhookController`, `ComparisonResultWebhookController`, `AllocationProgressWebhookController`, `RoomController::fallbackDistribution`, `MonitorController`, views `rooms/index` e `solverlogs`.

### RGN-007 — Remoção de `priority_weight` e Governança do Payload e Schema do Solver

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 02)
- **Enunciado normativo:** O SISTEMA DEVE remover o parâmetro `priority_weight` da configuração, da validação de request, da interface, do payload, do `.env.example`, do `docker-compose.yml`, da documentação e dos testes do Laravel, por não integrar o contrato atual do solver; manter `meta.version` igual a `1.1.0` no payload enviado ao solver; tratar o schema do solver como contrato versionado, limitando e documentando os campos extras aceitos conforme o schema; e permitir que relatórios antigos persistidos com `priority_weight` sejam abertos em tolerância somente leitura, sem reenvio do campo ao solver.
- **Gatilhos e pré-condições:** Montagem do payload do solver, validação de request de distribuição, renderização de interface e abertura de relatórios persistidos.
- **Comportamento obrigatório:** Remover `priority_weight` de todas as camadas operacionais do Laravel; manter `meta.version` em `1.1.0`; limitar e documentar campos extras conforme o schema aceito; abrir relatórios antigos em modo somente leitura.
- **Vedações:** É vedado reenviar `priority_weight` ao solver; é vedado implementar `priority_weight` no solver; é vedado ampliar o payload com campos não suportados pelo schema do solver.
- **DOS de origem:** `DOS-005`
- **Arquivos/componentes afetados:** `config/alocacao.php`, `DistributesRoomRequest`, `resources/views/rooms/index`, `resources/views/comparisonreports/show`, `RoomAllocationPayloadBuilder`, `.env.example`, `docker-compose.yml`, testes de payload.

### RGN-008 — Estado Durável, Idempotência e Concorrência das Execuções Assíncronas

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 02)
- **Enunciado normativo:** O SISTEMA DEVE persistir o estado de job/execução em armazenamento durável com `job_id`, status, progresso e chave de idempotência; registrar o estado antes do POST/outbox ao solver; centralizar a escrita de `school_classes` em serviço transacional; coordenar a concorrência entre produção e comparação; separar progresso de conclusão; alinhar `retry_after`, timeouts e `stop_grace_period`; adotar fila/worker dedicados para jobs longos; e, quando houver réplica, migrar cache, sessão e locks para backend compartilhado.
- **Gatilhos e pré-condições:** Execução de jobs assíncronos de distribuição, comparação, importação e reserva, incluindo despacho ao solver e recebimento de resultados.
- **Comportamento obrigatório:** Persistir estado durável com `job_id`, status, progresso e idempotência; registrar o estado antes do POST/outbox; centralizar escrita de `school_classes` em serviço transacional; coordenar concorrência; separar progresso de conclusão; alinhar tempos de fila/worker; usar backend compartilhado em cenário com réplica.
- **Vedações:** É vedado depender de cache de arquivo com TTL como fonte durável de roteamento ou idempotência; é vedado manter timeouts e `retry_after` incoerentes com jobs longos.
- **DOS de origem:** `DOS-006`
- **Arquivos/componentes afetados:** `ProcessRoomDistribution`, `ProcessAlgorithmComparison`, `ProcessImportSchoolClasses`, `ProcessReservation`, `AllocationResultWebhookController`, `AllocationStateService`, `config/cache.php`, `config/queue.php`, `docker/entrypoint.sh`, `docker-compose.yml`.

### RGN-009 — Defaults Seguros de Ambiente e Contrato Único de Variáveis

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 02)
- **Enunciado normativo:** O SISTEMA DEVE manter `.env.example` com defaults seguros de produção (`APP_DEBUG=false`, `RUN_SEEDERS=false`, `SESSION_SECURE_COOKIE=true`), validar no boot e recusar combinações inseguras fora do ambiente `dev`, definir contrato único para as variáveis de Skuld, Salas, Urano e Replicado sem segredos versionados, e adotar seeders idempotentes com chave natural única e fonte canônica por dado; `SALAS_FALLBACK_TO_URANO` deve ser removida ou efetivada conforme a decisão de reservas.
- **Gatilhos e pré-condições:** Inicialização da aplicação, configuração de ambiente e execução de seeders.
- **Comportamento obrigatório:** Aplicar defaults seguros; recusar combinações inseguras fora de `dev`; centralizar o contrato de variáveis; tornar seeders idempotentes com chave natural única e fonte canônica; remover ou efetivar `SALAS_FALLBACK_TO_URANO`.
- **Vedações:** É vedado versionar segredos; é vedado permitir `APP_DEBUG=true`, `RUN_SEEDERS=true` ou `SESSION_SECURE_COOKIE=false` como defaults de produção; é vedada a existência de variáveis sem contrato único.
- **DOS de origem:** `DOS-007`
- **Arquivos/componentes afetados:** `.env.example`, `docker-compose.yml`, `docker/entrypoint.sh`, `config/database.php`, `config/salas.php`, `config/app.php`, seeders.

### RGN-010 — Canonização Documental Operacional e Contrato Único de Referência

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 02)
- **Enunciado normativo:** QUANDO a documentação operacional for consolidada, O SISTEMA DEVE eleger `.env.example` e a seção de ambiente como contrato único de referência e atualizar `README.md`, `docs/visao-do-sistema.md` e `docs/operacao-distribuicao-salas.md` por remissão após o fechamento do contrato de código, registrando portas do solver `8001` em desenvolvimento e `8015` em produção, removendo a referência a `API_TOKEN` no solver, documentando endpoint e cabeçalho da Skuld, uso de `capacidade_sugerida`, fallback da Skuld, ausência de `priority_weight` e definição única de `ALOCACAO_SOLVER_*`.
- **Gatilhos e pré-condições:** Consolidação da documentação operacional após o fechamento do contrato de código.
- **Comportamento obrigatório:** Atualizar os documentos por remissão ao contrato único de ambiente; documentar endpoint e cabeçalho da Skuld, `capacidade_sugerida`, fallback, portas reais do solver, ausência de `API_TOKEN` no solver, ausência de `priority_weight` e definição única de `ALOCACAO_SOLVER_*`.
- **Vedações:** É vedada duplicação divergente de portas, tokens ou variáveis entre documentos; é vedado documentar `API_TOKEN` no solver ou valores secretos.
- **DOS de origem:** `DOS-026`
- **Arquivos/componentes afetados:** `README.md`, `docs/visao-do-sistema.md`, `docs/operacao-distribuicao-salas.md`, `.env.example`, `docker-compose.yml`.

### RGN-011 — Cobertura Automatizada dos Critérios de Aceite e Baseline Verde

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 02)
- **Enunciado normativo:** O SISTEMA DEVE dispor de testes automatizados de contrato com `Http::fake` para a integração Skuld, fallback, webhooks `401`/aceite, envio de `X-Webhook-Token`, estados/`425`/erro e ausência de `priority_weight`; factories determinísticas para `RoomFactory` e seed; suíte oficial de aceite executada no MariaDB do `docker-compose.test.yml`, mantendo SQLite apenas em testes unitários puros; e pipeline bloqueante com suíte de testes, `composer audit`, `npm audit` e gates mínimos.
- **Gatilhos e pré-condições:** Execução da suíte de testes e do pipeline de verificação.
- **Comportamento obrigatório:** Cobrir os contratos com testes automatizados determinísticos; executar a suíte oficial de aceite no MariaDB do compose de teste; manter pipeline bloqueante com suíte e auditorias de dependências.
- **Vedações:** É vedado manter a suíte oficial de aceite em SGBD distinto do alvo (MariaDB); é vedado consagrar comportamento divergente da diretriz em testes; é vedado manter testes com `priority_weight` ou token inválido esperando `404`.
- **DOS de origem:** `DOS-008`
- **Arquivos/componentes afetados:** `tests/`, `phpunit.xml`, `.env.testing`, `docker-compose.test.yml`, `Makefile`, `scripts/check-coverage.php`, `.github/workflows`, factories.

## 3. Diretrizes Técnicas e Arquiteturais Invariantes (`DTC-001` a `DTC-005`)

### DTC-001 — Unicidade da Fonte Documental Canônica e Alinhamento dos Guias Operacionais

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 01)
- **Diretriz:** QUANDO a descrição integral do comportamento atual for consolidada no documento canônico de visão do sistema, O SISTEMA DEVE manter o documento de apresentação principal do repositório, o guia de operação de distribuição de salas e o guia de implantação isentos de contradições factuais entre si e com remissão explícita ao documento canônico.
- **Justificativa:** Assegurar que os guias de apresentação, operação e implantação não contradigam o documento canônico.
- **Vedações:** É vedada a existência de contradições factuais entre os documentos referidos.
- **DOS de origem:** `DOS-028`
- **Arquivos/componentes afetados:** `README.md`, `docs/visao-do-sistema.md`, `docs/operacao-distribuicao-salas.md`, `docs/deploy/README.md`.

### DTC-002 — Centralização da Validação e Aplicação de Resultados do Solver

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 02)
- **Diretriz:** Centralizar em validador/serviço único a validação e aplicação de resultados de jobs do solver, compartilhado pelos controladores de webhook e pelo resgate, com flag explícita de parcialidade em cache, `SolverLog` e interface, mantendo ramos por controlador apenas como adaptadores.
- **Justificativa:** Uniformizar o mapeamento de estados do solver e evitar divergência entre os fluxos de webhook e de resgate.
- **Vedações:** É vedado manter ramos divergentes de tratamento de estado sem o validador compartilhado; é vedado descartar alocações parciais de `stopped`.
- **DOS de origem:** `DOS-004`
- **Arquivos/componentes afetados:** `AllocationResultWebhookController`, `ComparisonResultWebhookController`, `AllocationProgressWebhookController`, `RoomController`, `SolverLog`, views `rooms/index` e `solverlogs`.

### DTC-003 — Contrato Versionado de Schema e Payload do Solver

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 02)
- **Diretriz:** Tratar o schema e o payload do solver como contrato versionado, com `meta.version` igual a `1.1.0`, campos extras limitados e documentados conforme o schema aceito, e compatibilidade de leitura apenas para snapshots históricos persistidos.
- **Justificativa:** Eliminar parâmetro fora do contrato atual do solver e assegurar rastreabilidade do payload.
- **Vedações:** É vedado reenviar `priority_weight`; é vedado ampliar campos do payload além do schema aceito pelo solver.
- **DOS de origem:** `DOS-005`
- **Arquivos/componentes afetados:** `RoomAllocationPayloadBuilder`, `config/alocacao.php`, `DistributesRoomRequest`, views `rooms/index` e `comparisonreports/show`, testes de payload.

### DTC-004 — Pipeline de Verificação Bloqueante e Paridade de Ambiente de Teste

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 02)
- **Diretriz:** Adotar pipeline de verificação bloqueante com suíte de testes, `composer audit`, `npm audit` e gates mínimos, com paridade de SGBD entre a suíte oficial de aceite (MariaDB) e o ambiente alvo.
- **Justificativa:** Garantir baseline verde e proteção automatizada dos contratos de integração e de dependências.
- **Vedações:** É vedado manter pipeline não bloqueante; é vedado executar a suíte oficial de aceite em SGBD divergente do alvo.
- **DOS de origem:** `DOS-008`
- **Arquivos/componentes afetados:** `tests/`, `phpunit.xml`, `.env.testing`, `docker-compose.test.yml`, `Makefile`, `scripts/check-coverage.php`, `.github/workflows`.

### DTC-005 — Contrato Único de Ambiente como Fonte de Referência Operacional

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 02)
- **Diretriz:** Definir `.env.example` e a seção de ambiente como contrato único de referência para variáveis operacionais, com documentação por remissão e sem duplicação divergente de portas, tokens ou variáveis.
- **Justificativa:** Evitar contradições operacionais entre documentação e ambiente efetivo.
- **Vedações:** É vedada duplicação divergente de portas, tokens ou variáveis; é vedado versionar segredos.
- **DOS de origem:** `DOS-007`, `DOS-026`
- **Arquivos/componentes afetados:** `.env.example`, `docker-compose.yml`, `README.md`, `docs/visao-do-sistema.md`, `docs/operacao-distribuicao-salas.md`.

## 4. Casos de Teste Normativos Obrigatórios (`CTN-001` a `CTN-011`)

### CTN-001 — Verificação de Fidelidade Descritiva, Isolamento de Divergências e Imutabilidade Executável

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 01)
- **Vinculação:** `INV-001`, `RGN-001`, `RGN-002`, `DTC-001`
- **Dado:** O código-fonte vigente do sistema de alocação de salas e os documentos de apresentação, operação e implantação existentes no repositório.
- **Quando:** A documentação descritiva do estado atual for consolidada e confrontada com a árvore de código-fonte e de configuração.
- **Então:** O documento canônico de visão do sistema e os três documentos existentes retratam com exatidão o comportamento observado com indicação de arquivo e linha, isolam as divergências conhecidas e os itens pendentes de confirmação sem propor alterações no projeto, e nenhum arquivo de código, configuração, migração, visão ou teste apresenta modificação.
- **DOS de origem:** `DOS-028`

### CTN-002 — Contrato de Chamada à Skuld, `ano_sem`, `capacidade_sugerida` e Casamento Exato

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 02)
- **Vinculação:** `RGN-004`
- **Dado:** Cliente Skuld configurado com `SKULD_URL`, `SKULD_API_VERSION=v1` e `SKULD_API_KEY_QUERY` no ambiente, e resposta HTTP `200` com `predicoes` contendo pares `coddis|codtur`, `capacidade_sugerida` e `estmtr`.
- **Quando:** Uma predição é executada com `ano_sem` válido no formato `YYYYX` (`X` em `{1,2}`) e consumida pelo fluxo de distribuição.
- **Então:** A requisição envia `Accept: application/json` e `X-Skuld-Api-Key`, `ano_sem` é validado antes da chamada, a demanda usa `capacidade_sugerida` inteiro e não `estmtr`, e o casamento ocorre pela chave exata `coddis|codtur` sem normalização.
- **DOS de origem:** `DOS-002`, `DOS-008`

### CTN-003 — Fallback Local Integral em Falha Total da Skuld

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 02)
- **Vinculação:** `RGN-005`
- **Dado:** Skuld indisponível por erro HTTP, exceção de rede ou resposta vazia, com método de estimativa histórica configurado pelo operador e `estmtr` local preenchido.
- **Quando:** O disparo da distribuição ou da comparação de algoritmos chama a predição da Skuld.
- **Então:** O sistema adota fallback local integral preservando `historical_estimation_method` configurado e `estmtr` local, sem forçar `none`, e registra evento com o status HTTP ou motivo da falha sem dados sensíveis.
- **DOS de origem:** `DOS-003`, `DOS-008`

### CTN-004 — Turma Ausente em Resposta `200` da Skuld

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 02)
- **Vinculação:** `RGN-005`
- **Dado:** Resposta HTTP `200` da Skuld com predições que contêm uma turma e omitem outra específica, com `estmtr` local preenchido para a turma ausente.
- **Quando:** O payload é montado nos fluxos de produção e de comparação de algoritmos.
- **Então:** A turma presente usa `capacidade_sugerida` e a turma ausente usa o `estmtr` local bruto, sem aplicação de estimativa histórica, nos dois fluxos.
- **DOS de origem:** `DOS-003`, `DOS-008`

### CTN-005 — Rejeição `401` nos Webhooks e Envio de `X-Webhook-Token` ao Solver

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 02)
- **Vinculação:** `RGN-003`
- **Dado:** Os três endpoints de webhook (`allocation-progress`, `allocation-result` e `comparison-result`) com token compartilhado configurado, e o fluxo Laravel→solver em dispatch, stop e resgate.
- **Quando:** Uma requisição de webhook chega sem token, com token inválido ou com o token configurado; e o Laravel executa dispatch, stop e resgate ao solver.
- **Então:** Os webhooks rejeitam com `401` ausência ou invalidez de token e aceitam apenas o token configurado; o Laravel envia `X-Webhook-Token` nas três chamadas ao solver; resultado não é reaplicado após estado terminal.
- **DOS de origem:** `DOS-001`, `DOS-008`

### CTN-006 — Mapeamento de Estados do Solver, `425` e Payload de Erro

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 02)
- **Vinculação:** `RGN-006`
- **Dado:** Resultados de job do solver nos estados `optimal`, `feasible`, `stopped`, `infeasible`, `error`, payload `SolveErrorResponse`, atendimento HTTP `425` e progresso `100`.
- **Quando:** O Laravel recebe webhook de resultado/progresso ou resgata `/api/v1/jobs/{job_id}/result`.
- **Então:** `optimal` e `feasible` aplicam e concluem; `stopped` aplica parciais e sinaliza resultado parcial/interrompido sem concluído normal; `infeasible`, `error` e payload de erro registram falha sem aplicar alocações; `425` é tratado como ainda processando; progresso `100` não marca conclusão.
- **DOS de origem:** `DOS-004`, `DOS-008`

### CTN-007 — Ausência de `priority_weight` e `meta.version` do Payload

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 02)
- **Vinculação:** `RGN-007`
- **Dado:** Configuração, request, interface, `RoomAllocationPayloadBuilder`, `.env.example`, `docker-compose.yml`, documentação e testes do Laravel, além de relatório antigo persistido com `priority_weight`.
- **Quando:** O payload é montado e enviado ao solver e o relatório antigo é aberto.
- **Então:** Não há referência operacional a `priority_weight` nas camadas do Laravel; `meta.version` é `1.1.0`; campos extras permanecem limitados e documentados conforme o schema; o relatório antigo abre em tolerância somente leitura sem reenvio do campo.
- **DOS de origem:** `DOS-005`, `DOS-008`

### CTN-008 — Defaults Seguros de Ambiente e Ausência de Segredos Versionados

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 02)
- **Vinculação:** `RGN-009`
- **Dado:** `.env.example`, `docker-compose.yml`, `docker/entrypoint.sh`, configuração da aplicação e seeders.
- **Quando:** A aplicação é inicializada fora do ambiente `dev` e os seeders são executados.
- **Então:** `.env.example` apresenta `APP_DEBUG=false`, `RUN_SEEDERS=false` e `SESSION_SECURE_COOKIE=true`; combinações inseguras fora de `dev` são recusadas no boot; `SKULD_API_KEY_QUERY`, `SKULD_API_KEY_ADMIN` e `ALOCACAO_SOLVER_API_TOKEN` não são versionados; seeders são idempotentes com chave natural única.
- **DOS de origem:** `DOS-007`

### CTN-009 — Estado Durável, Idempotência e Concorrência Assíncronas

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 02)
- **Vinculação:** `RGN-008`
- **Dado:** Jobs de distribuição, comparação, importação e reserva, com cache de arquivo, fila e worker configurados.
- **Quando:** Um job é despachado, reenfileirado ou recebe resultado após reinício ou expiração de cache.
- **Então:** O estado com `job_id`, status, progresso e chave de idempotência está persistido em armazenamento durável antes do POST/outbox; a escrita de `school_classes` é transacional e centralizada; progresso não implica conclusão; `retry_after`, timeouts e `stop_grace_period` estão coerentes e jobs longos usam fila/worker dedicados.
- **DOS de origem:** `DOS-006`

### CTN-010 — Documentação Operacional Alinhada ao Contrato Efetivo

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 02)
- **Vinculação:** `RGN-010`
- **Dado:** `README.md`, `docs/visao-do-sistema.md`, `docs/operacao-distribuicao-salas.md`, `.env.example` e `docker-compose.yml`.
- **Quando:** A documentação operacional é confrontada com o contrato de código e ambiente.
- **Então:** Os documentos remetem ao contrato único de ambiente e registram endpoint e cabeçalho da Skuld, `capacidade_sugerida`, fallback da Skuld, portas `8001` em desenvolvimento e `8015` em produção, ausência de `API_TOKEN` no solver, ausência de `priority_weight` e definição única de `ALOCACAO_SOLVER_*`, sem contradições factuais.
- **DOS de origem:** `DOS-026`

### CTN-011 — Suíte Oficial de Aceite em MariaDB e Pipeline Bloqueante

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 02)
- **Vinculação:** `RGN-011`
- **Dado:** Suíte de testes do Laravel, `phpunit.xml`, `.env.testing`, `docker-compose.test.yml`, `Makefile` e pipeline de verificação.
- **Quando:** A suíte oficial de aceite é executada no MariaDB do compose de teste e o pipeline é disparado.
- **Então:** Os testes de contrato cobrem Skuld, fallback, webhooks `401`/aceite, `X-Webhook-Token`, estados/`425`/erro e ausência de `priority_weight`; factories são determinísticas; a suíte passa sem regressões no MariaDB; e o pipeline bloqueante executa suíte, `composer audit`, `npm audit` e gates mínimos.
- **DOS de origem:** `DOS-008`

## 5. Riscos Residuais Ativos (`RRS-001` a `RRS-002`)

### RRS-001 — Resumo da Volta 2 reincide em citações de linhas inexistentes do log anexado (FIS-001 da Volta 1 não resolvido)

- **Vigência:** Ativo (Aceito no Ciclo 02, Fase 4)
- **Etapa de origem:** `ETP-011` (Volta 2)
- **Deliberação de aceite:** `DLB-003` ([B] aprovação com ressalva, canal terminal)
- **Verificador de origem:** Conformidade Normativa, Escopo e Wiring Real
- **Enunciado do risco:** O resumo do implementador (`docs/auditoria/consolidado/execucao/ETP-011-volta-2-resumo-implementador.md`) cita numeração de linhas divergente do log anexado `ETP-011-volta-2-testes.log` (ex.: progresso e resultado citados nas linhas 79/83/84, que no arquivo correspondem a passos do build Docker; as posições reais são 136/140/142). O conteúdo substantivo da prova (337 testes, 1219 asserções, exit 0) é verdadeiro e confirmado pelo log; o risco residual é exclusivamente de fidelidade de citação linha a linha em evidência documental, sem efeito em código, testes ou comportamento.
- **Justificativa do aceite humano:** Implementação e wiring aprovados nos três eixos; suíte completa verde e determinística confirmada pelo log e pelo selo do orquestrador, com `STATUS_ANTI_REWARD_HACKING` aprovado; a imprecisão de numeração não afeta evidência substantiva já validada.
- **Evidência completa:** `docs/auditoria/consolidado/riscos-residuais-ciclo-02.md` (RRS-001).

### RRS-002 — Resumo da Volta 2 volta a citar linhas do log de teste que não existem no arquivo anexado (reincidência da mesma classe)

- **Vigência:** Ativo (Aceito no Ciclo 02, Fase 4)
- **Etapa de origem:** `ETP-011` (Volta 2)
- **Deliberação de aceite:** `DLB-003` ([B] aprovação com ressalva, canal terminal)
- **Verificador de origem:** Dados, Concorrência e Estabilidade
- **Enunciado do risco:** Reincidência da mesma classe de imprecisão documental do `RRS-001`, agora pela terceira vez consecutiva: o resumo da Volta 2 de `ETP-011` descreve "últimas 80 linhas nas linhas 4-83" e cita progresso/resultado/exit nas linhas 79/83/84, enquanto o log anexado tem 145 linhas e os marcos reais estão nas linhas 136/140/142. Contadores, asserções e exit code permanecem fiéis ao arquivo; apenas a indexação de linhas é imprecisa.
- **Justificativa do aceite humano:** Idêntica ao `RRS-001` (mesma deliberação `DLB-003`): sem efeito em código, testes ou evidência substantiva já validada.
- **Evidência completa:** `docs/auditoria/consolidado/riscos-residuais-ciclo-02.md` (RRS-002).
