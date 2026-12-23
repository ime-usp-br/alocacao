# RISCOS RESIDUAIS — CICLO 02

## RRS-001 — Resumo da Volta 2 reincide em citações de linhas inexistentes do log anexado (FIS-001 da Volta 1 não resolvido)

- **Origem:** FIS-001 (FIS-001)
- **Etapa:** ETP-011
- **Decisão:** DLB-003 ([B] aprovação com ressalva)
- **Canal da deliberação:** terminal
- **Motivo do aceite humano:** Implementacao e wiring aprovados nos tres eixos; suite completa verde e deterministica (OK 337 tests, 1219 assertions, exit 0) confirmada pelo log e pelo selo do orquestrador, com STATUS_ANTI_REWARD_HACKING APROVADO. O unico FIS remanescente e imprecisao de numeracao de linhas no texto do resumo do implementador, sem efeito em codigo, testes ou evidencia substantiva ja validada. Registro como risco residual e avanco.
- **Verificador:** Conformidade Normativa, Escopo e Wiring Real
- **Evidência:** `docs/auditoria/consolidado/execucao/ETP-011-volta-2-resumo-implementador.md:5` afirma "comando na linha 2, últimas 80 linhas de stdout/stderr nas linhas 4-83, progresso `337 / 337 (100%)` na linha 79, resultado `OK (337 tests, 1219 assertions)` na linha 83 e marcador `[EXIT] 0` na linha 84". Verificação direta em `docs/auditoria/consolidado/execucao/ETP-011-volta-2-testes.log`: a linha 79 é `#23 CACHED`, a linha 83 é o bloco `#25 [test vendor-dev 6/6] RUN mkdir ...` e a linha 84 é `#25 CACHED`; o comando está na linha 3 (não na 2), a saída do PHPUnit se estende até a linha 142, o progresso `337 / 337 (100%)` está na linha 136, `OK (337 tests, 1219 assertions)` na linha 140 e `[EXIT] 0` na linha 142. O conteúdo substantivo (337 testes, 1219 asserções, `[EXIT] 0`, sem `EXIT_CODE=0`) permanece verdadeiro, mas a citação de linhas é novamente divergente do arquivo — exatamente a exigência objetiva da FIS-001 da Volta 1, não cumprida pela segunda vez consecutiva.
- **Risco aceito:** Retificar o resumo da próxima volta para citar exatamente as linhas existentes do log anexado: comando `$ docker compose -p alocacao-test -f docker-compose.test.yml run --rm --build test` na linha 3, janela de saída que se estende até a linha 142, progresso `337 / 337 (100%)` na linha 136, `OK (337 tests, 1219 assertions)` na linha 140 e `[EXIT] 0` na linha 142, mantendo contadores e exit code idênticos ao arquivo de prova e sem reutilizar as linhas inexistentes 79/83/84.

## RRS-002 — Resumo da Volta 2 volta a citar linhas do log de teste que não existem no arquivo anexado (FIS-001 da Volta 1 não resolvido, reincidência da mesma classe)

- **Origem:** FIS-002 (FIS-001)
- **Etapa:** ETP-011
- **Decisão:** DLB-003 ([B] aprovação com ressalva)
- **Canal da deliberação:** terminal
- **Motivo do aceite humano:** Implementacao e wiring aprovados nos tres eixos; suite completa verde e deterministica (OK 337 tests, 1219 assertions, exit 0) confirmada pelo log e pelo selo do orquestrador, com STATUS_ANTI_REWARD_HACKING APROVADO. O unico FIS remanescente e imprecisao de numeracao de linhas no texto do resumo do implementador, sem efeito em codigo, testes ou evidencia substantiva ja validada. Registro como risco residual e avanco.
- **Verificador:** Dados, Concorrência e Estabilidade
- **Evidência:** `docs/auditoria/consolidado/execucao/ETP-011-volta-2-resumo-implementador.md:5` afirma "últimas 80 linhas de stdout/stderr nas linhas 4-83, progresso `337 / 337 (100%)` na linha 79, resultado `OK (337 tests, 1219 assertions)` na linha 83 e marcador `[EXIT] 0` na linha 84". No log anexado `ETP-011-volta-2-testes.log`, a linha 79 é `#24 [test vendor-dev 2/6] WORKDIR /app`, a linha 83 é `#25 [test vendor-dev 6/6] RUN mkdir ... php artisan package:discover --ansi` e a linha 84 é `#25 CACHED`; o arquivo tem 145 linhas (não 84), o progresso `337 / 337 (100%)` está na linha 136, o resultado `OK (337 tests, 1219 assertions)` na linha 140 e o marcador `[EXIT] 0` na linha 142. A exigência objetiva do FIS-001 da Volta 1 pedia exatamente as linhas 136, 140 e 142, que são precisamente as corretas neste log — a citação da Volta 2 as descumpre novamente. O conteúdo substantivo (337 testes, 1219 asserções, exit 0, sem a string `EXIT_CODE=0`) está correto, mas a exigência de fidelidade linha a linha permanece descumprida, agora pela terceira vez consecutiva.
- **Risco aceito:** Retificar o resumo da próxima volta para citar exatamente as linhas existentes do log anexado `ETP-011-volta-2-testes.log` (ou do log da volta corrente): progresso `337 / 337 (100%)` na linha 136, `OK (337 tests, 1219 assertions)` na linha 140, `[EXIT] 0` na linha 142 e total de 145 linhas no arquivo, removendo a afirmação falsa de "últimas 80 linhas nas linhas 4-83", mantendo contadores e exit code idênticos ao arquivo de prova e sem citar qualquer linha inexistente.

