# Manifesto do Ciclo 02

- **Ciclo:** 02
- **Status:** em execução
- **Atualizado em:** 2026-12-21T11:25:16-03:00
- **Commit base:** não disponível
- **Commit final:** 911c76d5e4ec0ca72107dc52f76a6ad80b3c9dcb
- **Plano durável:** `plano.md` (sha256: 88583adce6ac1a25085ebb63970a43dd6ae993d15f5b5d21182e9609fb822d4f)
- **Deliberação durável:** `deliberacao.md` (sha256: 96cbe4ef7117e56dd1837fbacb5f2fd1ca95b1862366923d0784231b355a870f)

## Rastreabilidade das Etapas

| Etapa | Título técnico | Commit | Status |
| --- | --- | --- | --- |
| ETP-001 | feat(skuld): alinhar contrato de consulta e chave de api | `pendente` | pendente |
| ETP-004 | feat(webhooks): centralizar validacao do token x-webhook-token | `pendente` | pendente |
| ETP-002 | feat(env): declarar variaveis da chave skuld no compose | `pendente` | pendente |
| ETP-005 | fix(solver): mapear estados parciais e resgate de forma uniforme | `pendente` | pendente |
| ETP-003 | fix(skuld): preservar fallback local e estmtr de turma ausente | `pendente` | pendente |
| ETP-006 | fix(solver): enviar x-webhook-token em dispatch stop e resgate | `pendente` | pendente |
| ETP-009 | feat(solver): persistir estado duravel e escrita transacional | `pendente` | pendente |
| ETP-011 | fix(env): aplicar defaults seguros e validacao de boot | `pendente` | pendente |
| ETP-007 | fix(payload): remover priority_weight de config request e ui | `pendente` | pendente |
| ETP-010 | fix(solver): registrar estado antes do post e isolar concorrencia | `pendente` | pendente |
| ETP-012 | fix(config): unificar variaveis de urano e dados de referencia | `pendente` | pendente |
| ETP-008 | refactor(payload): versionar schema 1.1.0 e tolerar relatorio legado | `pendente` | pendente |
| ETP-013 | test(skuld): cobrir contrato fallback e turma ausente | `pendente` | pendente |
| ETP-014 | test(webhooks): cobrir token 401 e envio coordenado | `pendente` | pendente |
| ETP-015 | test(solver): cobrir estados parciais 425 e payload de erro | `pendente` | pendente |
| ETP-016 | test(payload): comprovar ausencia de priority_weight e schema 1.1.0 | `pendente` | pendente |
| ETP-017 | test(env): comprovar defaults seguros seeders e factories | `pendente` | pendente |
| ETP-018 | test(suite): executar aceite em mariadb e unitarios sqlite | `pendente` | pendente |
| ETP-019 | test(ci): bloquear merge com testes e auditorias de dependencias | `pendente` | pendente |
| ETP-020 | docs: canonizar contrato operacional e remissoes de ambiente | `pendente` | pendente |
| ETP-021 | feat(fila): dedicar worker e fila longa para jobs longos | `pendente` | pendente |
| ETP-022 | feat(jobs): persistir estado de importacao e reserva | `pendente` | pendente |

## Commits do Ciclo

- nenhum commit de etapa registrado

## Artefatos

- `plano.md` e `deliberacao.md` são o núcleo decisório durável.
- `riscos-residuais.md` e `gate.md` são preservados quando existem.
- Artefatos brutos de execução são descartáveis e não integram este histórico.
- `plano.md` é registro histórico; instruções de execução já superadas não valem para ciclos futuros. A rastreabilidade corrente é este manifesto.
