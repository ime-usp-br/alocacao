# PLANO DE IMPLEMENTAÇÃO — CICLO 1

## 1. Cabeçalho, Escopo e Premissas

- **Ciclo:** 01
- **Data:** 2026-12-14 11:07:32
- **Commit HEAD auditado:** `860961eab0b7f108d1de3d6798dc0f5d432314fe`
- **Escopo fechado:** `DOS-028`
- **Proposta ativa:** sim — rodada estritamente documental que consolida o comportamento atual (*as-is*) em `docs/visao-do-sistema.md` e alinha `README.md`, `docs/operacao-distribuicao-salas.md` e `docs/deploy/README.md` ao documento canônico, sem alterar arquivos executáveis.
- **Normas atendidas:** `INV-001`, `RGN-001`, `RGN-002`, `DTC-001`, `CTN-001`.
- **Premissas verificadas no código (revalidadas por leitura direta no HEAD `860961e`):**
  - Esta rodada é estritamente documental e retrata o comportamento atual do sistema, sem alterar código-fonte, configurações, migrações, semeadores, rotas, visões ou testes (`INV-001`).
  - A validação de token nos três controladores de retorno do otimizador (`app/Http/Controllers/AllocationProgressWebhookController.php:16-18`, `app/Http/Controllers/AllocationResultWebhookController.php:23-25` e `app/Http/Controllers/ComparisonResultWebhookController.php:37-39`) encontra-se comentada; as rotas em `routes/api.php:24-31` não usam middleware de autenticação e o grupo `api` contém apenas `throttle:api` e `SubstituteBindings` (`app/Http/Kernel.php:43-47`).
  - O semestre ativo é determinado por `App\Models\SchoolTerm::getLatest()` (`app/Models/SchoolTerm.php:39-44`), e a restauração em `App\Services\AllocationStateService::restore()` (`app/Services/AllocationStateService.php:45-50`) aplica o estado salvo ao semestre mais recente, ignorando `$state->school_term_id`.
  - O método `App\Http\Controllers\RoomController::allocate()` (`app/Http/Controllers/RoomController.php:329-351`) persiste a alocação manual sem invocar `App\Models\Room::isCompatible()` (`app/Models/Room.php:38-67`), e o método `App\Http\Controllers\RoomController::reservation()` (`app/Http/Controllers/RoomController.php:654`) exige o papel `Administrador` via `hasRole(["Administrador"])` (`app/Http/Controllers/RoomController.php:656`), de modo que a permissão textual concedida ao `Operador` em `database/seeders/RolesAndPermissionsSeeder.php:46` nunca é consultada nesse caminho.
  - A chave `fallback_to_urano` em `config/salas.php:48` não é lida pelo código, pois `App\Jobs\ProcessReservation::shouldFallbackOnError()` (`app/Jobs/ProcessReservation.php:345-349`) retorna `false` fixo; a validação de `SALAS_API_URL` ocorre via `validateConfiguration()` chamada no construtor de `App\Services\SalasApiClient` (`app/Services/SalasApiClient.php:21-27,443-449`), e não na inicialização global do framework.
  - Em `routes/web.php:60,102`, a rota `schoolclasses.search` aponta para método inexistente em `App\Http\Controllers\SchoolClassController` e a rota `courseinformations.attach` possui caractere `}` excedente no caminho.

## 2. Matriz de Cobertura Obrigatória

| DOS | Natureza | ETPs que cobrem | Evidência de wiring real |
|---|---|---|---|
| `DOS-028` | CORRECAO_TECNICA_UNANIME | `ETP-001`, `ETP-002` | `ETP-001` → `docs/visao-do-sistema.md` (novo arquivo canônico). `ETP-002` → `README.md`, `docs/operacao-distribuicao-salas.md` e `docs/deploy/README.md` (remissão explícita ao canônico). |

**Partilha de arquivos-alvo (cada arquivo declarado uma única vez):**

- `ETP-001`: `docs/visao-do-sistema.md` (novo).
- `ETP-002`: `README.md`, `docs/operacao-distribuicao-salas.md`, `docs/deploy/README.md`.

Nenhum `DOS-xxx` da Seção 4 da deliberação fica fora desta matriz.

## 3. Etapas Atômicas

### ETP-001 — docs(visao): criar documento canonico as-is do sistema

- **Leis, Diretrizes e Achados atendidos:** `DOS-028`, `INV-001`, `RGN-001`, `RGN-002`, `DTC-001`, `CTN-001`.
- **Dependências (Depende de):** `Nenhuma`.
- **Alvos e Wiring Real (Onde entra e onde conecta):**
  - Arquivos a alterar/criar: `docs/visao-do-sistema.md` (novo arquivo).
  - Conexão no fluxo real de execução (*Wiring*): por ser artefato documental, o wiring verificável desta etapa é a estrutura interna do próprio documento — o corpo descritivo referencia a seção apartada "Divergências conhecidas" e o inventário `[a confirmar]`, e cada afirmação aponta para evidência `arquivo:linha`. A referência externa a este documento a partir dos guias operacionais é objeto da etapa seguinte; esta etapa não altera qualquer guia nem arquivo executável.
- **Fora de Escopo Explícito:** não alterar `README.md`, `docs/operacao-distribuicao-salas.md` nem `docs/deploy/README.md` (reservados a `ETP-002`); não alterar nenhum arquivo em `app/`, `config/`, `database/`, `routes/`, `resources/`, `tests/`, `docker/` ou `scripts/`; não editar `docs/auditoria/dicionario-de-siglas.md` nem demais artefatos de auditoria; não propor correções prescritivas, melhorias ou regras novas de negócio.
- **Critério de Aceite e Verificação Dinâmica:** a etapa é aceita somente se todos os itens numerados abaixo forem verdadeiros no commit isolado de `ETP-001`, condicionados ao HEAD `860961eab0b7f108d1de3d6798dc0f5d432314fe`:
  1. **Existência e seções.** `docs/visao-do-sistema.md` existe e contém as onze seções obrigatórias da proposta ativa: (1) visão geral e glossário alinhado a `docs/auditoria/dicionario-de-siglas.md`; (2) atores, papéis (`Administrador`, `Operador`, `Observador` e acesso público) e permissões efetivamente aplicadas; (3) arquitetura e componentes cobrindo os dezoito controladores, seis trabalhos em fila, doze serviços, dezessete modelos e quatorze comandos; (4) modelo de dados e invariantes com tabelas, chaves estrangeiras, cascatas e colunas reais das migrações; (5) fluxos de negócio ponta a ponta com pré-condições, passos e pós-condições; (6) integrações externas e contratos observados (Replicado, Urano, serviço Salas, otimizador Python, Skuld e SenhaÚnica); (7) operação, implantação, configuração e solução de problemas; (8) mapa completo de telas, rotas e autorização por perfil; (9) estado atual da suíte de testes, banco utilizado e fluxos sem cobertura; (10) seção apartada "Divergências conhecidas" conforme item 3; (11) inventário de fatos `[a confirmar]` conforme item 4. Verificação mecânica: `grep -c '^## ' docs/visao-do-sistema.md` retorna valor `>= 11` e cada um dos onze títulos é localizável.
  2. **Cobertura descritiva (seções 1 a 9).** Cada seção 1 a 9 trata integralmente o tópico correspondente e toda afirmação de comportamento cita evidência `arquivo:linha` do código, da configuração, das rotas, das migrações, das visões ou dos testes. Onde não houver verificação estática conclusiva (modo `SALAS_USE_API`, conexão Urano, disponibilidade do solver, acesso ao Replicado), o texto é marcado `[a confirmar]` com a condição exata faltante.
  3. **Seção "Divergências conhecidas" — categorias integrais da `RGN-002` e checklist fechado.** A seção deve catalogar, em texto estritamente descritivo e sem propor correções, **defeitos, comportamentos contraditórios, rotas inalcançáveis, métodos ausentes, parâmetros de configuração ignorados ou diferenças entre ambientes**, e conter, no mínimo, os seguintes itens enumerados, cada um com evidência `arquivo:linha` real ou registro explícito de não-confirmação no HEAD:
     1. `DOS-001` — webhooks de estado mutável sem autenticação efetiva, com as três camadas de evidência: rotas sem middleware `auth` em `routes/api.php:24-31`; grupo `api` com apenas `throttle:api` e `SubstituteBindings` em `app/Http/Kernel.php:43-47`; checagens comentadas em `app/Http/Controllers/AllocationProgressWebhookController.php:16-18`, `app/Http/Controllers/AllocationResultWebhookController.php:23-25` e `app/Http/Controllers/ComparisonResultWebhookController.php:37-39`; `tokenIsValid()` como código morto em `app/Http/Controllers/AllocationProgressWebhookController.php:107`, `app/Http/Controllers/AllocationResultWebhookController.php:367` e `app/Http/Controllers/ComparisonResultWebhookController.php:206`.
     2. `DOS-002` — estado de execução da distribuição em cache volátil com validade de quatro horas e sem persistência durável/idempotência (`app/Jobs/ProcessRoomDistribution.php:127-136`, `app/Jobs/ProcessLegacyRoomDistribution.php:114-121`, `app/Jobs/ProcessLegacyRoomDistribution.php:51-55`).
     3. `DOS-003` — alocação manual persiste o vínculo turma↔sala sem revalidar `Room::isCompatible()` nem abrir transação entre os `save()` (`app/Http/Controllers/RoomController.php:329-351`; regra de compatibilidade em `app/Models/Room.php:38-67`).
     4. `DOS-004` — a restauração de estado aplica o snapshot ao semestre obtido por `SchoolTerm::getLatest()`, ignorando `$state->school_term_id` e sem limpar turmas ausentes (`app/Services/AllocationStateService.php:45-50`).
     5. `DOS-009` — a primeira fase da distribuição legada (`phaseByCourse`) seleciona turmas sem excluir as já alocadas manualmente e grava `room_id` sobre elas (`app/Jobs/ProcessLegacyRoomDistribution.php:171-227`, gravação em `:214`).
     6. `DOS-012` — `RoomController::reservation()` exige o papel `Administrador` via `hasRole(["Administrador"])` (`app/Http/Controllers/RoomController.php:654-657`), enquanto o semeador concede a permissão textual `reservar salas no urano` ao `Operador` (`database/seeders/RolesAndPermissionsSeeder.php:33,46`); a permissão semeada é letra morta nesse caminho.
     7. `DOS-014` — retenção indefinida e ausência de expurgo: o agendador não registra comandos (`app/Console/Kernel.php:16-20`) e o serviço de reservas inclui `email`/`name` do usuário no contexto de log (`app/Services/ReservationApiService.php:625-632`).
     8. `DOS-015` — minimização de PII: o mapeador concatena o nome do solicitante ao título (`app/Services/ReservationMapper.php:517-528`) e insere o endereço eletrônico nas observações (`app/Services/ReservationMapper.php:580-581`); o método de exclusão de usuário está vazio (`app/Http/Controllers/UserController.php:104-107`).
     9. `DOS-016` — efeito destrutivo em cascata: exclusão de período/sala propaga sobre turmas (`database/migrations/2022_07_07_103208_create_school_classes_table.php:31-32`), exclusão de estado remove relatórios (`database/migrations/2026_06_22_000000_create_comparison_reports_table.php:18-19`) e tabelas de ligação usam restrição padrão (`database/migrations/2022_07_07_112225_create_instructor_school_class_table.php:17-18`, `database/migrations/2022_07_07_112442_create_class_schedule_school_class_table.php:17-18`).
     10. `DOS-017` — integridade ausente: `fusion_id` sem chave estrangeira (`database/migrations/2022_07_07_103208_create_school_classes_table.php:29`), `priorities` sem chave primária autoincremental (`database/migrations/2022_07_12_153433_create_priorities_table.php:16-23`) e tabelas de ligação sem unicidade composta (`database/migrations/2022_07_07_112225_create_instructor_school_class_table.php:17-18`, `database/migrations/2022_07_07_112442_create_class_schedule_school_class_table.php:17-18`), com escritas fora de transação em `app/Http/Controllers/RoomController.php:329-351`.
     11. `DOS-024` — regras de negócio fixadas no código: comparação estrita de capacidade, acréscimo de 20% para dobradinhas e bloqueio do bloco B para pós-graduação (`app/Models/Room.php:38-67`), filtros de importação por sufixo e exceções `MAT0112`, `MAT0111`, `MAT0121`, `MAE0116` (`app/Jobs/ProcessImportSchoolClasses.php:68-73`), com diferenças entre motor legado, modelo de sala e construtor de carga do otimizador.
     12. `DOS-029` — rotas defeituosas: `schoolclasses.search` aponta para método inexistente (`routes/web.php:60`) e `courseinformations.attach` contém `}` excedente (`routes/web.php:102`); a listagem compara coluna booleana com texto português (`app/Http/Controllers/SchoolClassController.php:54`).
     13. `DOS-032` — dados pessoais em artefato local: existe dump não rastreado com dados pessoais em `tmp/alocacao-300126-1652.sql`, diretório ignorado por `/tmp` em `.gitignore:21`.
     14. `DOS-035` — exclusão em lote sem tratamento de fusão: `destroyInBatch()` apenas desvincula pivôs e exclui (`app/Http/Controllers/SchoolClassController.php:274-290`), ao passo que `destroy()` desfaz ou reatribui o mestre da dobradinha (`app/Http/Controllers/SchoolClassController.php:208-231`).
     15. Diferença de ambiente de teste versus produção: a suíte usa SQLite `:memory:` (`phpunit.xml:24-25`, `.env.testing:12-13`), enquanto a conexão padrão da aplicação é MySQL/MariaDB (`config/database.php:18`).
     16. Turmas externas na listagem de salas: `RoomController::index()` carrega `schoolclasses` apenas por semestre, sem filtro `externa` (`app/Http/Controllers/RoomController.php:55-57`); `show()` aplica `externa = false` (`app/Http/Controllers/RoomController.php:116-119`) e `showFreeTime()` aplica `externa = false` à lista de turmas não alocadas (`app/Http/Controllers/RoomController.php:226-227`), de modo que a listagem de salas trata turmas externas de forma distinta das demais telas.
     A lista acima é fechada: nenhum desses dezesseis itens pode ser omitido; itens adicionais só podem ser acrescentados, nunca substituir os exigidos.
  4. **Inventário `[a confirmar]`.** O documento contém seção própria com cada fato dependente de ambiente/integração e a condição exata que falta validar (ex.: modo `SALAS_USE_API` em produção, conectividade Urano, disponibilidade do solver, acesso ao Replicado, credenciais Salas).
  5. **Revalidação de evidências.** Toda citação `arquivo:linha` do documento canônico é revalidada linha a linha contra o HEAD `860961eab0b7f108d1de3d6798dc0f5d432314fe` no momento da escrita; é vedado transcrever diretamente as citações das premissas deste plano sem reconferi-las no arquivo-fonte (`RGN-001`, Cláusula Pétrea).
  6. **Minimização de PII e segredos.** `docs/visao-do-sistema.md` não contém valores reais de `DB_PASSWORD`, `SENHAUNICA_SECRET`, `SALAS_API_PASSWORD`, `REPLICADO_PASSWORD`, tokens, connection strings com credencial embutida, hostname/IP de produção sensível, nem amostras reais de `codpes`, `nompes` ou `codema`; exemplos usam placeholders. Verificação: `grep -nEi 'DB_PASSWORD=[^[:space:]]|SENHAUNICA_SECRET=[^[:space:]]|SALAS_API_PASSWORD=[^[:space:]]|REPLICADO_PASSWORD=[^[:space:]]|(mysql|pgsql|redis)://[^:[:space:]]+:[^@[:space:]]+@|codpes[[:space:]]*[:=][[:space:]]*[0-9]{4,}|nompes[[:space:]]*[:=][[:space:]]*[A-Za-zÀ-ú]|codema[[:space:]]*[:=][[:space:]]*[^[:space:]]+' docs/visao-do-sistema.md` não retorna ocorrência.
  7. **Imutabilidade executável.** `git status --short` mostra somente `docs/visao-do-sistema.md` como arquivo novo e nenhuma modificação em `app/`, `config/`, `database/`, `routes/`, `resources/`, `tests/`, `docker/` ou `scripts/` (`INV-001`, `CTN-001`).
- **Testes obrigatórios (`CTN-001`):** não há arquivo de teste automatizado a criar ou atualizar, pois `INV-001` veda alteração da suíte neste ciclo. A prova de conformidade é auditiva e usa os comandos explícitos dos itens 1, 6 e 7 (`grep -c '^## ' docs/visao-do-sistema.md`; varredura de segredos/PII; `git status --short`).
- **Status de Execução (Fase 4):** `[ ] Pendente`

### ETP-002 — docs(guias): alinhar guias existentes ao documento canonico

- **Leis, Diretrizes e Achados atendidos:** `DOS-028`, `INV-001`, `RGN-001`, `RGN-002`, `DTC-001`, `CTN-001`.
- **Dependências (Depende de):** `ETP-001`.
- **Alvos e Wiring Real (Onde entra e onde conecta):**
  - Arquivos a alterar: `README.md`, `docs/operacao-distribuicao-salas.md`, `docs/deploy/README.md`.
  - Conexão no fluxo real de execução (*Wiring*): os três guias passam a conter remissão explícita a `docs/visao-do-sistema.md` (criado em `ETP-001`) e são retificados para não contradizer o comportamento observado no código nem entre si (`DTC-001`). Nenhum outro arquivo é alvo desta etapa.
- **Fora de Escopo Explícito:** não alterar `docs/visao-do-sistema.md` (pertence a `ETP-001`); não alterar código-fonte PHP, `.env.example`, `.env.testing`, `docker-compose.yml`, `docker-compose.test.yml`, `Makefile`, `phpunit.xml`, scripts shell, migrações, visões ou testes; preservar integralmente `docs/auditoria/dicionario-de-siglas.md` e os demais artefatos de auditoria.
- **Critério de Aceite e Verificação Dinâmica:** a etapa é aceita somente se todos os itens abaixo forem verdadeiros, no commit isolado de `ETP-002` e no HEAD `860961eab0b7f108d1de3d6798dc0f5d432314fe`:
  1. **Remissão canônica (`DTC-001`).** `README.md`, `docs/operacao-distribuicao-salas.md` e `docs/deploy/README.md` contêm referência explícita a `docs/visao-do-sistema.md`.
  2. **Contradições nominais em `README.md`.**
     - `DOS-001`: a menção de token compartilhado como autenticação dos webhooks (`README.md:218`) é retificada para registrar que a checagem está comentada nos três controladores (`app/Http/Controllers/AllocationProgressWebhookController.php:16-18`, `app/Http/Controllers/AllocationResultWebhookController.php:23-25`, `app/Http/Controllers/ComparisonResultWebhookController.php:37-39`) e que as rotas não exigem autenticação (`routes/api.php:24-31`).
     - `DOS-013`: a apresentação de `SALAS_USE_API=true` (`README.md:167`) e de `SALAS_FALLBACK_TO_URANO=false` (`README.md:176`) como comportamento efetivo é corrigida para refletir o padrão `false` de `use_api` (`config/salas.php:47`), o padrão `true` de `fallback_to_urano` e a ausência de leitura dessa chave por `ProcessReservation::shouldFallbackOnError()` (`app/Jobs/ProcessReservation.php:345-349`).
     - `DOS-021`: a afirmação de que administradores são notificados (`README.md:183`) é corrigida para refletir `notify_on_failure` padrão `false` (`config/salas.php:162`).
  3. **Contradições nominais em `docs/operacao-distribuicao-salas.md`.**
     - `DOS-012`: a afirmação de que `Administrador` ou `Operador` podem reservar (`docs/operacao-distribuicao-salas.md:23`) é corrigida para a exigência real do papel `Administrador` em `RoomController::reservation()` (`app/Http/Controllers/RoomController.php:654-657`), registrando que a permissão semeada ao `Operador` (`database/seeders/RolesAndPermissionsSeeder.php:46`) não é consultada nesse caminho.
     - `DOS-017`: o esquema é corrigido para remover `numvag` de `school_classes` (`docs/operacao-distribuicao-salas.md:83`), substituir `nome`/`numpes` por `codpes`/`nompes`/`codema` em `instructors` (`docs/operacao-distribuicao-salas.md:87`; `database/migrations/2022_07_07_110204_create_instructors_table.php:19-22`) e remover `id` de `priorities` (`docs/operacao-distribuicao-salas.md:91`; `database/migrations/2022_07_12_153433_create_priorities_table.php:16-23`).
     - `DOS-010`: a descrição que apresenta apenas `average_plus_stddev` (`docs/operacao-distribuicao-salas.md:174,228`) é corrigida para explicitar as duas fórmulas vigentes — média simples arredondada persistida na importação quando a diferença supera 7% (`app/Services/HistoricalEnrollmentService.php:29,71-80`; `app/Console/Commands/UpdateAllocations.php:181`) e média acrescida de três desvios-padrão limitada a 100 alunos no envio ao otimizador (`app/Services/HistoricalEnrollmentService.php:42-49,75-80`).
  4. **Contradições nominais em `docs/deploy/README.md`.**
     - `DOS-018`: a afirmação de que `SALAS_API_URL` é validada no boot (`docs/deploy/README.md:108`) é corrigida para a validação em `SalasApiClient::validateConfiguration()`, chamada no construtor (`app/Services/SalasApiClient.php:21-27,443-449`).
     - `DOS-022`: o texto de cópia de segurança (`docs/deploy/README.md:245-260`) explicita o escopo local dos scripts do repositório (`scripts/backup-db.sh`), que complementam e não substituem o backup central da infraestrutura.
  5. **Coerência entre guias.** Os três documentos não contradizem entre si nem o documento canônico nos fatos enumerados nos itens 2 a 4; afirmações dependentes de ambiente permanecem marcadas `[a confirmar]` com a condição exata faltante.
  6. **Minimização de PII e segredos.** Os três guias não contêm valores reais de `DB_PASSWORD`, `SENHAUNICA_SECRET`, `SALAS_API_PASSWORD`, `REPLICADO_PASSWORD`, tokens, connection strings com credencial embutida, hostname/IP de produção sensível, nem amostras reais de `codpes`, `nompes` ou `codema`; exemplos usam placeholders. Verificação: `git diff --name-only | xargs -r grep -nEi 'DB_PASSWORD=[^[:space:]]|SENHAUNICA_SECRET=[^[:space:]]|SALAS_API_PASSWORD=[^[:space:]]|REPLICADO_PASSWORD=[^[:space:]]|(mysql|pgsql|redis)://[^:[:space:]]+:[^@[:space:]]+@|codpes[[:space:]]*[:=][[:space:]]*[0-9]{4,}|nompes[[:space:]]*[:=][[:space:]]*[A-Za-zÀ-ú]|codema[[:space:]]*[:=][[:space:]]*[^[:space:]]+'` não retorna ocorrência.
  7. **Revalidação de evidências.** Toda citação `arquivo:linha` inserida nos três guias é revalidada contra o HEAD `860961eab0b7f108d1de3d6798dc0f5d432314fe` no momento da escrita, vedada a transcrição direta das premissas deste plano.
  8. **Imutabilidade e escopo.** `git diff --name-only` comprova que somente `README.md`, `docs/operacao-distribuicao-salas.md` e `docs/deploy/README.md` foram modificados; nenhum arquivo executável ou de auditoria foi tocado (`INV-001`, `CTN-001`).
- **Testes obrigatórios (`CTN-001`):** não há teste automatizado a criar ou atualizar (`INV-001`). A prova é auditiva e usa `git diff --name-only`, a varredura de segredos/PII do item 6 e a conferência nominal dos itens 2 a 4.
- **Status de Execução (Fase 4):** `[ ] Pendente`

## 4. Grafo de Dependências (DAG)

```mermaid
graph TD
  ETP001[ETP-001] --> ETP002[ETP-002]
```

## 5. Riscos, Rollback e Observações

- **Riscos por etapa:**
  - `ETP-001`: risco de propagar citações `arquivo:linha` desatualizadas ou de omitir divergência obrigatória. Mitigação: item 5 (revalidação linha a linha contra o HEAD) e checklist fechado do item 3.
  - `ETP-001`/`ETP-002`: risco de incorporar segredo, connection string ou PII real aos arquivos versionados. Mitigação: cláusula negativa e varredura obrigatória (itens 6 de cada etapa), dada a existência do dump `tmp/alocacao-300126-1652.sql`.
  - `ETP-002`: risco de introduzir contradição entre os três guias ou de alterar arquivo fora do conjunto autorizado. Mitigação: itens 2 a 5 e item 8 (`git diff --name-only`).
- **Estratégia de rollback:** cada etapa altera somente arquivos Markdown e pode ser revertida atomicamente via controle de versão; `ETP-001` cria um único arquivo novo e `ETP-002` modifica exatamente três guias, sem dependência de dados ou migrações.
- **Observações:** não há migrações de banco de dados neste ciclo. A criação de teste automatizado é vedada por `INV-001`, logo a verificação de `CTN-001` é auditiva e apoiada nos comandos explícitos dos critérios.

## 6. Verificação Global do Plano

- [x] 100% dos `DOS-xxx` da Seção 4 estão cobertos (`DOS-028`).
- [x] Toda regra `RGN`/`INV`/`DTC` aplicável está mapeada (`INV-001`, `RGN-001`, `RGN-002`, `DTC-001`).
- [x] Todo `CTN-xxx` relevante (`CTN-001`) tem procedimento e comando explícito de verificação, sem criação de teste vedada por `INV-001`.
- [x] Nenhuma etapa cria código órfão ou wiring fictício; a remissão dos guias ao canônico é alvo exclusivo de `ETP-002`.
- [x] O DAG não tem ciclos (`ETP-001 → ETP-002`).
- [x] A Matriz de Cobertura declara cada arquivo-alvo exatamente uma vez, sem sobreposição entre `ETP-001` (1 arquivo) e `ETP-002` (3 arquivos).
- [x] Nenhuma etapa altera `.gitignore`, `docs/auditoria/_arquivo/` ou `docs/planos/`.
