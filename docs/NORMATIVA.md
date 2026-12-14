# NORMATIVA — CODAR

## Cabeçalho de Vigência

- **Ciclo de referência:** 01
- **Origem:** Modo Híbrido v2 (importação determinística).

## 1. Invariantes

### INV-001 — Preservação Integral do Comportamento Executável na Rodada Documental

- **Cláusula Pétrea:** Sim
- **Vigência:** Ativa (Criada no Ciclo 01)
- **Enunciado:** ENQUANTO vigorar o escopo exclusivamente documental de retrato do estado atual do sistema, O SISTEMA NÃO DEVE sofrer modificações em código-fonte, arquivos de configuração, migrações de banco de dados, semeadores, rotas, modelos de visualização ou suíte de testes automatizados, restringindo-se todas as intervenções à produção e à retificação de artefatos documentais descritivos.
- **DOS de origem:** `DOS-028`

## 2. Regras

### RGN-001 — Prevalência do Código-Fonte Vigente e Evidência Rastreável na Documentação

- **Cláusula Pétrea:** Sim
- **Vigência:** Ativa (Criada no Ciclo 01)
- **Enunciado:** QUANDO houver divergência entre a documentação preexistente e o comportamento efetivamente executado pelo código-fonte vigente, O SISTEMA DEVE ter sua documentação retificada para refletir fielmente o comportamento observado no código, acompanhada de referência exata de arquivo e linha e de marcação explícita de confirmação pendente para todo aspecto que dependa de ambiente externo não verificável estaticamente.
- **DOS de origem:** `DOS-028`

### RGN-002 — Segregação Descritiva das Divergências Conhecidas e Decisões Pendentes

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 01)
- **Enunciado:** QUANDO forem constatados defeitos, comportamentos contraditórios, rotas inalcançáveis, métodos ausentes, parâmetros de configuração ignorados ou diferenças entre ambientes no estado atual, O SISTEMA DEVE tê-los catalogados em seção apartada de divergências conhecidas no documento canônico de visão do sistema, relatando estritamente o comportamento executado hoje sem prescrever correções, melhorias ou regras futuras.
- **DOS de origem:** `DOS-028`

## 3. Diretrizes

### DTC-001 — Unicidade da Fonte Documental Canônica e Alinhamento dos Guias Operacionais

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 01)
- **Enunciado:** QUANDO a descrição integral do comportamento atual for consolidada no documento canônico de visão do sistema, O SISTEMA DEVE manter o documento de apresentação principal do repositório, o guia de operação de distribuição de salas e o guia de implantação isentos de contradições factuais entre si e com remissão explícita ao documento canônico.
- **DOS de origem:** `DOS-028`

## 4. Casos de Teste

### CTN-001 — Verificação de Fidelidade Descritiva, Isolamento de Divergências e Imutabilidade Executável

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 01)
- **Enunciado:** QUANDO os artefatos documentais do ciclo forem auditados, O SISTEMA DEVE comprovar cobertura completa do escopo descritivo com evidências de arquivo e linha, presença de seção apartada de divergências conhecidas e de inventário de fatos pendentes de confirmação, bem como ausência absoluta de alterações em arquivos executáveis.
- **Vinculação:** `INV-001`, `RGN-001`, `RGN-002`, `DTC-001`
- **Dado:** O código-fonte vigente do sistema de alocação de salas e os documentos de apresentação, operação e implantação existentes no repositório.
- **Quando:** A documentação descritiva do estado atual for consolidada e confrontada com a árvore de código-fonte e de configuração.
- **Então:** O documento canônico de visão do sistema e os três documentos existentes retratam com exatidão o comportamento observado com indicação de arquivo e linha, isolam as divergências conhecidas e os itens pendentes de confirmação sem propor alterações no projeto, e nenhum arquivo de código, configuração, migração, visão ou teste apresenta modificação.
- **DOS de origem:** `DOS-028`

## 5. Riscos Residuais
