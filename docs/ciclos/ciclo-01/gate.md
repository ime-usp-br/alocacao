# PARECER DO GATE DE PLANEJAMENTO — CICLO 01

- **Ciclo:** 01
- **Data:** 2026-12-14 11:15:18
- **Plano auditado:** `docs/auditoria/consolidado/plano-implementacao-ciclo-01.md`
- **Exigências:** `docs/auditoria/consolidado/exigencias-plano-ciclo-01.md`
- **Volta:** 2

## 1. Lista Fechada de Julgamento

- PLN-001: CUMPRIDO
- PLN-002: CUMPRIDO
- PLN-003: CUMPRIDO
- PLN-004: CUMPRIDO

## 2. Justificativa por Item

### PLN-001

- **Critério de Baixa:** O critério de aceite de `ETP-001` é integralmente verificável no commit isolado da própria etapa (nenhuma de suas cláusulas depende de alteração produzida por `ETP-002`), e a Matriz de Cobertura declara cada arquivo-alvo exatamente uma vez, sem sobreposição entre `ETP-001` e `ETP-002`.
- **Evidência no plano revisado:** `ETP-001` — campo "Alvos e Wiring Real" declara que "A referência externa a este documento a partir dos guias operacionais é objeto da etapa seguinte; esta etapa não altera qualquer guia nem arquivo executável", e o "Fora de Escopo Explícito" reserva `README.md`, `docs/operacao-distribuicao-salas.md` e `docs/deploy/README.md` a `ETP-002`. Os sete itens do critério de aceite de `ETP-001` (existência e onze seções, cobertura descritiva, checklist de divergências, inventário `[a confirmar]`, revalidação, minimização de PII e `git status --short` restrito ao arquivo novo) são verificáveis no commit isolado da etapa; nenhum faz referência a remissão produzida por `ETP-002`. A Matriz de Cobertura (Seção 2) declara a partilha "cada arquivo declarado uma única vez": `ETP-001` → 1 arquivo, `ETP-002` → 3 arquivos, sem sobreposição, corroborada pelo checklist da Seção 6. Não resta no plano a asserção de que o canônico "é referenciado a partir de `README.md`" dentro de `ETP-001`.
- **Resultado:** `CUMPRIDO`

### PLN-002

- **Critério de Baixa:** O plano contém, no item (10) de `ETP-001`, a lista integral das categorias da `RGN-002` (incluindo as expressões "defeitos" e "métodos ausentes") e um subcritério enumerando nominalmente os itens obrigatórios do catálogo acima; o Validador do Gate consegue verificar item a item a presença de cada divergência no documento canônico sem interpretar categorias abertas.
- **Evidência no plano revisado:** O catálogo de "Divergências conhecidas" (seção obrigatória (10) do documento, detalhada no item 3 do critério de aceite de `ETP-001`, renumerado de parágrafo único para checklist) reproduz integralmente as categorias da `RGN-002` — "defeitos, comportamentos contraditórios, rotas inalcançáveis, métodos ausentes, parâmetros de configuração ignorados ou diferenças entre ambientes" — e exige que cada item tenha "evidência `arquivo:linha` real ou registro explícito de não-confirmação no HEAD", declarando a lista como fechada. Os dezesseis subitens enumerados cobrem nominalmente todos os itens exigidos: `DOS-001` (com as três camadas de evidência: `routes/api.php:24-31`, `app/Http/Kernel.php:43-47`, checagens comentadas nos três controladores e `tokenIsValid()` como código morto), `DOS-002`, `DOS-003`, `DOS-004`, `DOS-009`, `DOS-012`, `DOS-014`, `DOS-015`, `DOS-016`, `DOS-017`, `DOS-024`, `DOS-029`, `DOS-032`, `DOS-035`, SQLite `:memory:` versus MariaDB e turmas externas no `index` de salas. Em `ETP-002`, a asserção genérica foi substituída por listagem nominal das contradições por guia: `README.md` (`DOS-001`, `DOS-013`, `DOS-021`), `docs/operacao-distribuicao-salas.md` (`DOS-012`, `DOS-017`, `DOS-010`) e `docs/deploy/README.md` (`DOS-018`, `DOS-022`) — os oito `DOS` adiados mapeados estão presentes, com o item 5 de coerência agora vinculado aos fatos enumerados nos itens 2 a 4.
- **Resultado:** `CUMPRIDO`

### PLN-003

- **Critério de Baixa:** Cada citação das premissas do plano é confirmável por leitura direta do arquivo no HEAD de referência, e o critério de `ETP-001` contém cláusula explícita de revalidação `arquivo:linha` contra o HEAD no momento da escrita — condição material para a validade da evidência exigida pela Cláusula Pétrea `RGN-001`.
- **Evidência no plano revisado:** As seis âncoras apontadas foram corrigidas na Seção 1 e confirmadas por leitura direta deste Validador no HEAD `860961eab0b7f108d1de3d6798dc0f5d432314fe`: `SchoolTerm::getLatest()` em `app/Models/SchoolTerm.php:39-44`; construtor com chamada a `validateConfiguration()` em `app/Services/SalasApiClient.php:21-27` e método em `:443-449`; `schoolclasses.search` em `routes/web.php:60` e `courseinformations/attach}` em `routes/web.php:102`; `Room::isCompatible()` em `app/Models/Room.php:38-67`; início de `restore()` em `app/Services/AllocationStateService.php:45`; início de `reservation()` em `app/Http/Controllers/RoomController.php:654` com `hasRole(["Administrador"])` em `:656`. As demais citações das premissas também conferem (`routes/api.php:24-31`, `app/Http/Kernel.php:43-47`, checagens comentadas nos três controladores, `RolesAndPermissionsSeeder.php:46`, `config/salas.php:48`, `ProcessReservation.php:345-349` retornando `false` fixo). O critério de aceite de `ETP-001` contém o item 5 "Revalidação de evidências", exigindo revalidação linha a linha contra o HEAD no momento da escrita e vedando a transcrição direta das premissas do plano; `ETP-002` reproduz a cláusula no item 7 para os três guias.
- **Resultado:** `CUMPRIDO`

### PLN-004

- **Critério de Baixa:** Os critérios de aceite dos dois ETPs contêm a cláusula de minimização com lista de padrões proibidos e o comando de varredura correspondente; a varredura dos quatro artefatos produzidos não retorna credencial, connection string ou amostra real de dado pessoal.
- **Evidência no plano revisado:** `ETP-001` item 6 e `ETP-002` item 6 contêm a cláusula negativa objetiva vedando valores reais de `DB_PASSWORD`, `SENHAUNICA_SECRET`, `SALAS_API_PASSWORD`, `REPLICADO_PASSWORD`, tokens, connection strings com credencial embutida, hostname/IP de produção sensível e amostras reais de `codpes`, `nompes`/`codema`, com exigência de placeholders. Cada item declara o comando de varredura correspondente: `grep -nEi` com a lista de padrões sobre `docs/visao-do-sistema.md` em `ETP-001` e `git diff --name-only | xargs -r grep -nEi` com os mesmos padrões sobre os três guias em `ETP-002`, ambos com resultado esperado "não retorna ocorrência". A Seção 5 registra a mitigação do risco explicitamente em razão do dump `tmp/alocacao-300126-1652.sql`. Os artefatos ainda não foram produzidos (etapas `[ ] Pendente`), portanto a segunda parte do critério ("a varredura dos quatro artefatos produzidos não retorna...") é a cláusula de aceite que a Fase 4 deverá executar; o plano a contém de forma objetiva e verificável.
- **Resultado:** `CUMPRIDO`

## 3. Observações

- Verificação de conformidade normativa (Seções 2 e 5 da deliberacao-ciclo-01): o plano revisado não reintroduz nenhuma opção rejeitada — todas as menções a `DOS-001`, `DOS-002`, `DOS-029`, `DOS-032`, `DOS-035` e demais itens `ADIADA` são estritamente descritivas (catálogo de divergências e retificação de guias), sem alteração de código, configuração, rotas, migrações ou testes; não toca `.gitignore`, `docs/auditoria/_arquivo/` nem `docs/planos/`; não trata norma revogada como ativa (nenhuma revogação no ciclo). Nenhuma violação flagrante da `NORMATIVA.md`.
- Não bloqueante: os padrões de varredura dos itens 6 de `ETP-001`/`ETP-002` (ex.: `codema[[:space:]]*[:=][[:space:]]*[^[:space:]]+` e `nompes[[:space:]]*[:=][[:space:]]*[A-Za-zÀ-ú]`) também casam exemplos no formato `chave: valor` mesmo com placeholder; cabe à Fase 4 redigir exemplos de placeholder que não acionem a varredura ou justificar o ajuste do literal — a cláusula e o comando exigidos pelo PLN-004 estão presentes, sem impacto no julgamento.
- Não bloqueante: a numeração do catálogo em `ETP-001` migrou do antigo "item (10)" para o item 3 do critério renumerado, com correspondência explícita à seção (10) do documento canônico no item 1; o julgamento foi por cumprimento material conforme a regra 8 do protocolo.

## 4. Veredito

STATUS_GATE: APROVADO
