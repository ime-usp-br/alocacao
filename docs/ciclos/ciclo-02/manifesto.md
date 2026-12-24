# Manifesto do Ciclo 02

- **Ciclo:** 02
- **Status:** fechado
- **Atualizado em:** 2026-12-24T10:00:11-03:00
- **Commit base:** a8e42187e57092fd546ec6e3d9efc1ec379c0dd5
- **Commit final:** 191e9282ce471f550faddb1839b771e0e9bb07ce
- **Plano durável:** `plano.md` (sha256: 2dae13075b75145a9f3a5ef13e41a280a018de95680e3f8c7d9463a3479e9586)
- **Deliberação durável:** `deliberacao.md` (sha256: 22583add04c100c6f0b9acb8e28869580910feecd7302fff2f11d87a284cfa62)

## Rastreabilidade das Etapas

| Etapa | Título técnico | Commit | Status |
| --- | --- | --- | --- |
| ETP-001 | feat(skuld): alinhar contrato de consulta e chave de api | `58c5a9c493dd` | concluida |
| ETP-004 | feat(webhooks): centralizar validacao do token x-webhook-token | `2512a0b9c9d6` | concluida |
| ETP-002 | feat(env): declarar variaveis da chave skuld no compose | `a85253e90b30` | concluida |
| ETP-005 | fix(solver): mapear estados parciais e resgate de forma uniforme | `00c15315f5ca` | concluida |
| ETP-003 | fix(skuld): preservar fallback local e estmtr de turma ausente | `b60aa4ac813c` | concluida |
| ETP-006 | fix(solver): enviar x-webhook-token em dispatch stop e resgate | `c581f843b74a` | concluida |
| ETP-009 | feat(solver): persistir estado duravel e escrita transacional | `29b50a602d4f` | concluida |
| ETP-011 | fix(env): aplicar defaults seguros e validacao de boot | `6ef71eb15838` | ressalva |
| ETP-007 | fix(payload): remover priority_weight de config request e ui | `c56014a91ab9` | concluida |
| ETP-010 | fix(solver): registrar estado antes do post e isolar concorrencia | `9329c9484fdc` | concluida |
| ETP-012 | fix(config): unificar variaveis de urano e dados de referencia | `0eb46a0a411f` | concluida |
| ETP-008 | refactor(payload): versionar schema 1.1.0 e tolerar relatorio legado | `6f00488647d2` | concluida |
| ETP-013 | test(skuld): cobrir contrato fallback e turma ausente | `b1aacbed780a` | concluida |
| ETP-014 | test(webhooks): cobrir token 401 e envio coordenado | `c1c7b38bf3bf` | concluida |
| ETP-015 | test(solver): cobrir estados parciais 425 e payload de erro | `f8aca3d491d0` | concluida |
| ETP-016 | test(payload): comprovar ausencia de priority_weight e schema 1.1.0 | `fae342f124ae` | concluida |
| ETP-017 | test(env): comprovar defaults seguros seeders e factories | `5636e4e7a302` | concluida |
| ETP-018 | test(suite): executar aceite em mariadb e unitarios sqlite | `ee000c69a72c` | concluida |
| ETP-019 | test(ci): bloquear merge com testes e auditorias de dependencias | `1ec83432ffb8` | concluida |
| ETP-020 | docs: canonizar contrato operacional e remissoes de ambiente | `191e9282ce47` | concluida |
| ETP-021 | feat(fila): dedicar worker e fila longa para jobs longos | `c995296818a3` | concluida |
| ETP-022 | feat(jobs): persistir estado de importacao e reserva | `ac4a870d03be` | concluida |

## Commits do Ciclo

- `58c5a9c493dd` feat(skuld): alinhar contrato de consulta e chave de api
- `2512a0b9c9d6` feat(webhooks): centralizar validacao do token x-webhook-token
- `a85253e90b30` feat(env): declarar variaveis da chave skuld no compose
- `00c15315f5ca` fix(solver): mapear estados parciais e resgate de forma uniforme
- `b60aa4ac813c` fix(skuld): preservar fallback local e estmtr de turma ausente
- `c581f843b74a` fix(solver): enviar x-webhook-token em dispatch stop e resgate
- `29b50a602d4f` feat(solver): persistir estado duravel e escrita transacional
- `6ef71eb15838` fix(env): aplicar defaults seguros e validacao de boot
- `c56014a91ab9` fix(payload): remover priority_weight de config request e ui
- `9329c9484fdc` fix(solver): registrar estado antes do post e isolar concorrencia
- `0eb46a0a411f` fix(config): unificar variaveis de urano e dados de referencia
- `6f00488647d2` refactor(payload): versionar schema 1.1.0 e tolerar relatorio legado
- `b1aacbed780a` test(skuld): cobrir contrato fallback e turma ausente
- `c1c7b38bf3bf` test(webhooks): cobrir token 401 e envio coordenado
- `f8aca3d491d0` test(solver): cobrir estados parciais 425 e payload de erro
- `fae342f124ae` test(payload): comprovar ausencia de priority_weight e schema 1.1.0
- `5636e4e7a302` test(env): comprovar defaults seguros seeders e factories
- `c995296818a3` feat(fila): dedicar worker e fila longa para jobs longos
- `ac4a870d03be` feat(jobs): persistir estado de importacao e reserva
- `ee000c69a72c` test(suite): executar aceite em mariadb e unitarios sqlite
- `1ec83432ffb8` test(ci): bloquear merge com testes e auditorias de dependencias
- `191e9282ce47` docs: canonizar contrato operacional e remissoes de ambiente

## Artefatos

- `plano.md` e `deliberacao.md` são o núcleo decisório durável.
- `riscos-residuais.md` e `gate.md` são preservados quando existem.
- Artefatos brutos de execução são descartáveis e não integram este histórico.
- `plano.md` é registro histórico; instruções de execução já superadas não valem para ciclos futuros. A rastreabilidade corrente é este manifesto.
