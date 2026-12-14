# DELIBERAÇÃO DO CICLO 01 — MODO HÍBRIDO v2

- **Ciclo:** 01
- **Origem:** importação determinística do Modo Híbrido v2.

## 1. Resumo da Rodada (Ciclo 01)

- **Itens no escopo aprovado:** 1
- **Aprovadas:** 1
- **Adiadas:** 35
- **Descartadas:** 0

## 2. Ata das Deliberações do Ciclo 01

### DOS-001 — Webhooks do solver sem autenticação efetiva

- **Natureza:** DIRETRIZ_TECNICA_RECOMENDADA
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar qualquer alteração técnica nos controladores e nas rotas de retorno do serviço de otimização, registrando o fato observado — a saber, que a validação do cabeçalho de autenticação encontra-se comentada nos três controladores de retorno — apenas como comportamento atual e na seção de divergências conhecidas da documentação.
- **Condicionantes do decisor:** É vedado descomentar a verificação de token, alterar rotas ou modificar testes automatizados nesta rodada.
- **Vedações (opções rejeitadas):** Reativação imediata do cabeçalho de autenticação em comparação de tempo constante; implementação de assinatura criptográfica do corpo da requisição ou autenticação mútua na camada de transporte nesta rodada.
- **Impacto normativo:** Nenhum preceito de alteração de código promulgado neste ciclo; o fato observado subordina-se ao registro descritivo previsto em `RGN-001` e `RGN-002`.
- **Justificativa da decisão:** O objetivo exclusivo do ciclo corrente é documentar o sistema exatamente como ele opera no estado atual, abstendo-se de introduzir modificações no projeto.

### DOS-002 — Estado de execução e idempotência da distribuição em cache volátil

- **Natureza:** DIRETRIZ_TECNICA_RECOMENDADA
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar qualquer mudança no armazenamento de estado de execução dos trabalhos de distribuição, limitando-se a descrever na documentação o uso atual do armazenamento em cache com validade de quatro horas e a busca sequencial de identificadores de período letivo.
- **Condicionantes do decisor:** É vedado criar tabelas de controle de execução, alterar o serviço de cache ou implementar rotinas de supervisão de tempo limite nesta rodada.
- **Vedações (opções rejeitadas):** Persistência do estado de execução em tabela durável com índice por identificador de trabalho e chave de idempotência; adoção de armazenamento compartilhado externo com persistência nesta rodada.
- **Impacto normativo:** Nenhum preceito de alteração de código promulgado neste ciclo; o comportamento observado subordina-se a `RGN-001` e `RGN-002`.
- **Justificativa da decisão:** A alteração do mecanismo de estado constitui reforma arquitetural incompatível com a diretriz de produzir apenas a documentação descritiva do sistema vigente.

### DOS-003 — Alocação manual sem validação de invariantes

- **Natureza:** DELIBERACAO_POLITICA_NEGOCIO
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar a deliberação sobre mudanças nas regras de alocação manual e documentar apenas o comportamento atual, registrando que o controlador de alocação manual persiste o vínculo entre turma e sala sem executar a verificação de compatibilidade de capacidade, horário, bloco e natureza externa.
- **Condicionantes do decisor:** O comportamento deve ser descrito fielmente no fluxo de alocação manual e listado na seção de divergências conhecidas, sem alterar o controlador nem a requisição de formulário.
- **Vedações (opções rejeitadas):** [A] Validar sempre no servidor e rejeitar conflitos; [B] Permitir exceção explícita mediante justificativa auditável; [C] Promulgar como regra definitiva a validação exclusiva na etapa de reserva.
- **Impacto normativo:** Nenhuma regra prescritiva de negócio promulgada neste ciclo; o comportamento atual é documentado nos termos de `RGN-001` e `RGN-002`.
- **Justificativa da decisão:** A definição de novas travas de negócio alteraria o comportamento do produto, extrapolando o escopo estritamente documental definido pelo decisor.

### DOS-004 — Semestre ativo e semântica de snapshot e restauração

- **Natureza:** DELIBERACAO_POLITICA_NEGOCIO
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar qualquer alteração na mecânica de captura e restauração de estados de alocação, documentando que o semestre ativo é obtido pelo maior ano e maior período cadastrados e que a operação de restauração aplica o estado salvo sobre o semestre mais recente, ignorando o identificador de semestre gravado no estado e sem limpar turmas ausentes do registro salvo.
- **Condicionantes do decisor:** Catalogar o comportamento observado na descrição dos fluxos e na seção de divergências conhecidas, sem modificar o serviço de estado de alocação.
- **Vedações (opções rejeitadas):** [A] Restringir a restauração apenas ao semestre corrente; [B] Tratar o registro como estado datado vinculado ao seu próprio semestre com limpeza de turmas ausentes; [C] Implementar restauração parcial com relatório de divergências.
- **Impacto normativo:** Nenhuma regra prescritiva promulgada neste ciclo; o comportamento observado é documentado conforme `RGN-001` e `RGN-002`.
- **Justificativa da decisão:** O ciclo destina-se a retratar o comportamento real executado pelo serviço de restauração, sem corrigir nem redefinir sua semântica no código.

### DOS-005 — Stack em fim de suporte e vulnerabilidades de dependências

- **Natureza:** DIRETRIZ_TECNICA_RECOMENDADA
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar qualquer atualização de pacotes, bibliotecas ou imagem de execução, documentando apenas as versões atualmente declaradas e travadas no repositório.
- **Condicionantes do decisor:** É vedado alterar os manifestos de dependências ou a definição da imagem de contêiner nesta rodada.
- **Vedações (opções rejeitadas):** Atualização imediata de pacotes com alertas de segurança e migração faseada de versão da linguagem e do arcabouço; manutenção formal com aplicação de correções retroativas nesta rodada.
- **Impacto normativo:** Nenhum preceito de atualização técnica promulgado neste ciclo.
- **Justificativa da decisão:** A atualização de dependências modifica o ambiente de execução e foge ao objetivo de documentar o estado atual do projeto.

### DOS-006 — Ausência de integração contínua e portões de qualidade

- **Natureza:** DIRETRIZ_TECNICA_RECOMENDADA
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar a criação de fluxos automatizados de integração contínua, documentando apenas que a verificação atual é executada manualmente e que o verificador de cobertura existente no repositório não possui acionamento automático.
- **Condicionantes do decisor:** É vedado adicionar arquivos de automação de repositório ou alterar alvos de construção nesta rodada.
- **Vedações (opções rejeitadas):** Adoção de fluxo automatizado bloqueante em propostas de mudança com auditoria de dependências e execução de testes; execução parcial apenas no ramo principal nesta rodada.
- **Impacto normativo:** Nenhum preceito de automação promulgado neste ciclo.
- **Justificativa da decisão:** A implantação de ferramentas de integração contínua constitui alteração de projeto fora do escopo documental.

### DOS-007 — Baseline de testes quebrada e banco de teste contraditório

- **Natureza:** DIRETRIZ_TECNICA_RECOMENDADA
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar o saneamento da suíte de testes e a padronização do banco de dados de teste, documentando na seção de testes e na seção de divergências conhecidas a configuração atual em banco em memória na configuração local do executor de testes versus o serviço MariaDB definido na pilha de contêineres de teste, bem como o estado atual das falhas observadas.
- **Condicionantes do decisor:** É vedado alterar arquivos de configuração de testes, variáveis de ambiente de teste ou classes de teste nesta rodada.
- **Vedações (opções rejeitadas):** Padronização imediata em MariaDB com correção de fábricas e testes; adoção de matriz dupla de execução nesta rodada.
- **Impacto normativo:** Nenhum preceito de alteração da suíte promulgado neste ciclo; o estado observado é retratado conforme `RGN-001` e `RGN-002`.
- **Justificativa da decisão:** A correção de testes e de configurações de execução é vedada em uma rodada dedicada exclusivamente à documentação do estado atual.

### DOS-008 — Topologia de execução e governança de implantação

- **Natureza:** DIRETRIZ_TECNICA_RECOMENDADA
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar mudanças na topologia de contêineres, filas, armazenamento de sessão e estratégia de migração, documentando fielmente o funcionamento atual da pilha de implantação, do processo trabalhador único e do script de inicialização.
- **Condicionantes do decisor:** É vedado modificar os arquivos de orquestração de contêineres, scripts de entrada ou configurações de armazenamento nesta rodada; apenas a documentação de implantação deve ser alinhada ao comportamento real.
- **Vedações (opções rejeitadas):** Migração para armazenamento distribuído com travas atômicas, separação de filas e remoção de migrações da inicialização; reconfiguração do processo trabalhador nesta rodada.
- **Impacto normativo:** Nenhum preceito de alteração de infraestrutura promulgado neste ciclo.
- **Justificativa da decisão:** O escopo exige descrever a operação e a implantação tais como estão configuradas hoje, sem alterar os artefatos de infraestrutura.

### DOS-009 — Precedência da alocação manual sobre motores automáticos

- **Natureza:** DELIBERACAO_POLITICA_NEGOCIO
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar alterações nos motores de distribuição automática e documentar o comportamento observado em cada motor, explicitando que a primeira fase por curso da distribuição legada sobrescreve turmas já alocadas manualmente, ao passo que as demais fases legadas e o otimizador externo preservam alocações prévias.
- **Condicionantes do decisor:** Registrar a divergência entre o comentário interno do código legado e o comportamento executado na seção de divergências conhecidas, sem alterar o trabalho de distribuição legada.
- **Vedações (opções rejeitadas):** [A] Alterar ambos os motores para ignorar integralmente turmas com sala atribuída; [B] Permitir que os motores sobrescrevam livremente para revisão posterior; [C] Criar marcação explícita de fixação de sala na interface.
- **Impacto normativo:** Nenhuma regra prescritiva promulgada neste ciclo; o fato observado é documentado conforme `RGN-001` e `RGN-002`.
- **Justificativa da decisão:** Qualquer alteração no algoritmo legado mudaria o comportamento do sistema, o que está fora do escopo documental.

### DOS-010 — Fórmula canônica de demanda histórica

- **Natureza:** DELIBERACAO_POLITICA_NEGOCIO
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar a unificação ou separação estrutural das colunas de demanda e documentar com precisão as duas fórmulas hoje presentes no serviço de histórico de matrículas: a média simples arredondada gravada no banco durante a importação quando a diferença supera sete por cento, e a média acrescida de três desvios-padrão limitada ao teto de cem alunos enviada na carga de dados ao otimizador.
- **Condicionantes do decisor:** Descrever ambas as fórmulas e o comportamento em caso de falha de consulta ao banco acadêmico na documentação canônica e na seção de divergências conhecidas, sem modificar o serviço de cálculo.
- **Vedações (opções rejeitadas):** [A] Persistir média somada ao desvio-padrão em campo único; [B] Persistir e utilizar apenas a média simples em todos os fluxos; [C] Criar novos campos distintos no banco de dados nesta rodada.
- **Impacto normativo:** Nenhuma regra prescritiva promulgada neste ciclo; o comportamento observado é documentado conforme `RGN-001` e `RGN-002`.
- **Justificativa da decisão:** A documentação deve explicar com exatidão os cálculos que o código executa hoje, sem alterar o modelo de dados nem as fórmulas vigentes.

### DOS-011 — Autorização centralizada e rotas sem autenticação

- **Natureza:** DIRETRIZ_TECNICA_RECOMENDADA
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar a reestruturação das rotas e políticas de acesso, documentando em tabela completa todas as rotas existentes, a presença do filtro de bloqueio de mutações para o perfil observador e a verificação específica que cada controlador efetivamente aplica ou deixa de aplicar.
- **Condicionantes do decisor:** É vedado adicionar filtros de autenticação às rotas ou alterar controladores nesta rodada; as rotas internas sem verificação de sessão devem constar em divergências conhecidas.
- **Vedações (opções rejeitadas):** Aplicação de grupo de autenticação nas rotas internas com políticas por recurso; criação de auxiliar centralizado de verificação nesta rodada.
- **Impacto normativo:** Nenhum preceito de alteração de segurança promulgado neste ciclo; o estado observado é documentado conforme `RGN-001` e `RGN-002`.
- **Justificativa da decisão:** Alterar o controle de acesso das rotas modificaria o comportamento executável da aplicação, contrariando o escopo documental.

### DOS-012 — Autoridade de reserva de salas entre Operador e Administrador

- **Natureza:** DELIBERACAO_POLITICA_NEGOCIO
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar a decisão sobre a política de autoridade de reserva e documentar o estado atual: o semeador de papéis concede a permissão textual de reservar salas ao perfil Operador, porém o método de reserva no controlador de salas exige explicitamente o papel Administrador.
- **Condicionantes do decisor:** Corrigir a documentação operacional para refletir essa exigência real do controlador e registrar o descompasso entre o semeador e o controlador na seção de divergências conhecidas.
- **Vedações (opções rejeitadas):** [A] Alterar o controlador para permitir que o Operador realize reservas; [B] Remover a permissão do semeador de banco de dados nesta rodada; [C] Criar permissões granulares por modalidade de reserva.
- **Impacto normativo:** Nenhuma regra prescritiva promulgada neste ciclo; a divergência observada é documentada conforme `RGN-001` e `RGN-002`.
- **Justificativa da decisão:** O objetivo desta rodada é documentar o conflito existente entre a permissão semeada e a trava do controlador, sem alterar nenhum dos dois arquivos de código.

### DOS-013 — Fluxo de reserva no Urano legado versus serviço Salas e caminho alternativo

- **Natureza:** DELIBERACAO_POLITICA_NEGOCIO
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar a desativação do fluxo legado ou a alteração da integração com o serviço externo de reservas, documentando ambos os caminhos existentes no código, o valor padrão desativado da chave de uso do serviço externo, a gravação direta nas tabelas do banco legado mediante identificador único de usuário e o fato de que a chave de configuração de caminho alternativo nunca é lida pelo código.
- **Condicionantes do decisor:** Marcar como pendente de confirmação qual modalidade encontra-se ativa no ambiente produtivo e registrar a configuração inoperante de caminho alternativo na seção de divergências conhecidas.
- **Vedações (opções rejeitadas):** [A] Migrar definitivamente o código para o serviço oficial e remover o legado; [B] Alterar o fluxo legado para utilizar conta dedicada com trilha de auditoria; [C] Implementar chaveamento auditado entre os dois fluxos nesta rodada.
- **Impacto normativo:** Nenhuma regra prescritiva promulgada neste ciclo; os contratos e divergências observados são documentados conforme `RGN-001` e `RGN-002`.
- **Justificativa da decisão:** A documentação deve retratar com fidelidade como os dois modos de reserva funcionam hoje no código e corrigir afirmações imprecisas nos guias existentes.

### DOS-014 — Retenção, expurgo e mascaramento de dados pessoais em registros de log

- **Natureza:** DELIBERACAO_POLITICA_NEGOCIO
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar a definição de prazos de descarte e a implementação de rotinas de limpeza ou mascaramento, documentando que o agendador de tarefas do sistema não possui comandos registrados, que as tabelas históricas acumulam registros sem expurgo automático e que o serviço de reservas inclui nome e endereço eletrônico nos registros de log independentemente da chave de contexto estendido.
- **Condicionantes do decisor:** Registrar a chave de configuração não lida e a retenção indefinida na seção de divergências conhecidas, sem alterar o agendador nem os serviços de log.
- **Vedações (opções rejeitadas):** [A] Implementar tabela de retenção, tarefa diária de expurgo e mascaramento em logs; [B] Configurar tempo de vida automático no gerenciador de banco de dados; [C] Anonimizar o histórico operacional nesta rodada.
- **Impacto normativo:** Nenhuma regra prescritiva promulgada neste ciclo; o comportamento observado é documentado conforme `RGN-001` e `RGN-002`.
- **Justificativa da decisão:** A criação de rotinas de expurgo e mascaramento alteraria o código-fonte e o ciclo de vida dos dados, saindo do escopo documental.

### DOS-015 — Minimização de dados pessoais no serviço Salas, transparência e direitos do titular

- **Natureza:** DELIBERACAO_POLITICA_NEGOCIO
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar alterações nos dados enviados ao serviço externo de reservas e na gestão de usuários, documentando que o mapeador de reservas de importação concatena o nome do solicitante ao título e insere o endereço eletrônico no campo de observações, e que o método de exclusão no controlador de usuários encontra-se vazio.
- **Condicionantes do decisor:** Descrever o formato exato dos dados enviados na seção de integrações externas e registrar o método vazio de exclusão de usuário em divergências conhecidas.
- **Vedações (opções rejeitadas):** [A] Remover nome e endereço eletrônico dos campos livres e criar fluxos de atendimento ao titular; [B] Manter apenas o nome em campo restrito; [C] Formalizar aviso de privacidade na interface nesta rodada.
- **Impacto normativo:** Nenhuma regra prescritiva promulgada neste ciclo; o estado observado é documentado conforme `RGN-001` e `RGN-002`.
- **Justificativa da decisão:** O ciclo limita-se a documentar os contratos de dados e controladores tais como estão implementados hoje.

### DOS-016 — Política de exclusão, retenção e integridade destrutiva em cascata

- **Natureza:** DELIBERACAO_POLITICA_NEGOCIO
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar qualquer alteração nas restrições de chave estrangeira do banco de dados, documentando no modelo de dados que a exclusão de período letivo ou de sala propaga exclusão em cascata sobre as turmas, que as tabelas de ligação de turmas utilizam restrição padrão sem cascata e que a exclusão de um estado de alocação remove em cascata os relatórios de comparação vinculados.
- **Condicionantes do decisor:** Registrar o efeito combinado das regras de cascata e de restrição na seção de modelo de dados e em divergências conhecidas, sem criar nem editar migrações.
- **Vedações (opções rejeitadas):** [A] Implementar exclusão lógica e arquivamento; [B] Substituir cascata por bloqueio de exclusão nas migrações; [C] Alterar controladores de exclusão nesta rodada.
- **Impacto normativo:** Nenhuma regra prescritiva promulgada neste ciclo; o modelo de dados atual é documentado conforme `RGN-001` e `RGN-002`.
- **Justificativa da decisão:** O esquema de banco de dados deve ser documentado exatamente como definido pelas migrações atuais, sem alterações estruturais.

### DOS-017 — Integridade de dados de fusões, tabelas de ligação e escritas transacionais

- **Natureza:** DIRETRIZ_TECNICA_RECOMENDADA
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar a criação de chaves estrangeiras, índices de unicidade e envoltórios transacionais, documentando que a coluna de vínculo de fusão na tabela de turmas não possui restrição de chave estrangeira no banco, que a tabela de prioridades não possui chave primária autoincremental, que as tabelas de ligação não possuem restrição de unicidade composta e quais fluxos executam escritas fora de transação.
- **Condicionantes do decisor:** Corrigir no guia operacional a descrição das colunas reais das tabelas e listar as ausências de restrição em divergências conhecidas.
- **Vedações (opções rejeitadas):** Criação de chave estrangeira com anulação automática, deduplicação de tabelas de ligação e transações por registro; bloqueio de exclusão por chave estrangeira restritiva nesta rodada.
- **Impacto normativo:** Nenhum preceito de alteração de esquema promulgado neste ciclo; o esquema real é documentado conforme `RGN-001` e `RGN-002`.
- **Justificativa da decisão:** Modificações no esquema relacional e em transações de código estão fora do escopo documental.

### DOS-018 — Contratos de integração externa com Salas, otimizador e serviço preditivo

- **Natureza:** DIRETRIZ_TECNICA_RECOMENDADA
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar mudanças nos clientes de integração externa, documentando os contratos atualmente observados: ausência de paginação na leitura de salas e reservas, limpeza do token em erro de autenticação sem nova autenticação dentro do laço de repetição, formato da carga enviada ao otimizador e ao serviço preditivo, e validação do endereço do serviço de reservas apenas no momento de instanciação do cliente.
- **Condicionantes do decisor:** Corrigir nos documentos de implantação e operação a afirmação incorreta de que o endereço do serviço de reservas seria validado na inicialização da aplicação.
- **Vedações (opções rejeitadas):** Implementação de paginação completa, renovação automática de sessão no laço de repetição e validação de pertencimento de identificadores; congelamento formal de contrato via código nesta rodada.
- **Impacto normativo:** Nenhum preceito de alteração de clientes externos promulgado neste ciclo; os contratos observados são documentados conforme `RGN-001`, `RGN-002` e `DTC-001`.
- **Justificativa da decisão:** A documentação deve descrever o comportamento real dos clientes de integração e eliminar as contradições documentais identificadas.

### DOS-019 — Arquitetura de modelos e controladores e múltiplos caminhos de escrita de sala

- **Natureza:** DIRETRIZ_TECNICA_RECOMENDADA
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar qualquer refatoração de arquitetura, documentando na visão de arquitetura e componentes as responsabilidades atuais de cada controlador, modelo, trabalho em fila, serviço e comando, bem como todos os caminhos do código que alteram o identificador de sala das turmas.
- **Condicionantes do decisor:** É vedado extrair classes, mover métodos ou alterar a estrutura de pastas do código nesta rodada.
- **Vedações (opções rejeitadas):** Extração de serviço único de aplicação de alocação e separação de camadas de domínio e integração; extração parcial de clientes HTTP nesta rodada.
- **Impacto normativo:** Nenhum preceito de refatoração promulgado neste ciclo.
- **Justificativa da decisão:** A organização interna do código deve apenas ser mapeada para orientação de futuros mantenedores, sem refatoração nesta rodada.

### DOS-020 — Desempenho, consultas repetitivas, transações longas e ausência de limites

- **Natureza:** DIRETRIZ_TECNICA_RECOMENDADA
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar otimizações de consultas e de processamento em lote, documentando o comportamento atual das rotas de salas compatíveis e de horários livres, do trabalho de importação, do processo de reserva com limitação de taxa e do trabalho de comparação de algoritmos.
- **Condicionantes do decisor:** É vedado alterar consultas Eloquent, adicionar paginação ou modificar limites de tempo de execução nesta rodada.
- **Vedações (opções rejeitadas):** Reescrita de verificação de conflitos em linguagem de consulta estruturada com índices, paginação e tetos de processamento; adição de cache de período letivo no código nesta rodada.
- **Impacto normativo:** Nenhum preceito de otimização de código promulgado neste ciclo.
- **Justificativa da decisão:** Alterações voltadas a desempenho modificam o código executável e estão fora do escopo documental.

### DOS-021 — Observabilidade, alertas e monitoramento do otimizador

- **Natureza:** DIRETRIZ_TECNICA_RECOMENDADA
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar a instrumentação de métricas, alertas e monitoramento ativo de tempo limite, documentando como funcionam hoje a rota de verificação de saúde, os quatro pontos de consulta de progresso no controlador de monitoramento, os registros de execução do otimizador e a configuração de notificações desativada por padrão.
- **Condicionantes do decisor:** Corrigir no documento principal a afirmação de que alertas e notificações de falha estariam ativos por padrão, sem alterar o código de registro de logs.
- **Vedações (opções rejeitadas):** Instrumentação de rastreamento distribuído, correlação de requisições, alertas automatizados e rotina de verificação de tempo limite; alteração do formato de saída de logs nesta rodada.
- **Impacto normativo:** Nenhum preceito de instrumentação promulgado neste ciclo; a correção documental subordina-se a `RGN-001` e `DTC-001`.
- **Justificativa da decisão:** O ciclo deve documentar os mecanismos reais de monitoramento existentes e remover promessas de alertas não implementados.

### DOS-022 — Metas de recuperação, escopo de cópia de segurança e encerramento do trabalhador

- **Natureza:** DELIBERACAO_POLITICA_NEGOCIO
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar mudanças na rotina de cópia de segurança e no tempo de encerramento gracioso dos contêineres, documentando o funcionamento exato dos scripts manuais de cópia e restauração de banco de dados, o armazenamento no volume local e a diferença entre o tempo de parada do contêiner trabalhador e o tempo máximo dos trabalhos em fila.
- **Condicionantes do decisor:** Ajustar o guia de implantação para distinguir claramente o que os scripts locais executam daquilo que depende de rotina externa da infraestrutura, marcando a política externa como pendente de confirmação.
- **Vedações (opções rejeitadas):** [A] Formalizar delegação integral à infraestrutura sem ressalvas; [B] Implementar agendamento automatizado de cópia externa e testes de restauração nesta rodada; [C] Contratar ou integrar solução gerenciada de recuperação de desastres nesta rodada.
- **Impacto normativo:** Nenhuma regra prescritiva de infraestrutura promulgada neste ciclo; a descrição documental subordina-se a `RGN-001` e `DTC-001`.
- **Justificativa da decisão:** A documentação de cópia de segurança e recuperação deve limitar-se ao que está efetivamente implementado nos scripts do repositório.

### DOS-023 — Publicidade de horários e grade curricular e acesso a páginas internas

- **Natureza:** DELIBERACAO_POLITICA_NEGOCIO
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar mudanças na visibilidade das páginas de horários e grade curricular, documentando no mapa de interface e permissões quais rotas são acessíveis sem autenticação hoje, quais dados de disciplinas e docentes são exibidos e quais métodos de edição não verificam sessão.
- **Condicionantes do decisor:** Registrar a ausência de verificação de sessão nos métodos de edição da grade curricular e de observações na seção de divergências conhecidas, sem alterar os controladores.
- **Vedações (opções rejeitadas):** [A] Alterar os controladores de edição para exigir autenticação nesta rodada; [B] Exigir autenticação em todas as rotas de consulta de horários; [C] Ocultar nomes de docentes nas visualizações públicas nesta rodada.
- **Impacto normativo:** Nenhuma regra prescritiva promulgada neste ciclo; o comportamento observado é documentado conforme `RGN-001` e `RGN-002`.
- **Justificativa da decisão:** O controle de acesso vigente deve ser retratado exatamente como opera hoje, sem modificar a visibilidade das rotas no código.

### DOS-024 — Regras de compatibilidade, blocos e exceções fixadas no código

- **Natureza:** DELIBERACAO_POLITICA_NEGOCIO
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar a parametrização unificada das regras de negócio, documentando todas as regras e exceções atualmente fixadas no código: a comparação estrita de capacidade na verificação de compatibilidade de sala, o acréscimo de vinte por cento na demanda de dobradinhas no modelo de sala, a restrição do bloco B para pós-graduação, os filtros de importação por sufixo de turma e as disciplinas tratadas como exceção.
- **Condicionantes do decisor:** Descrever cada regra com sua localização exata no código e listar as diferenças de critério entre o motor legado, o modelo de sala e o construtor de carga do otimizador na seção de divergências conhecidas.
- **Vedações (opções rejeitadas):** [A] Mover as regras para configuração unificada entre os motores nesta rodada; [B] Promulgar as exceções atuais como política normativa imutável; [C] Implementar controle de vigência com data de expiração no código.
- **Impacto normativo:** Nenhuma regra prescritiva promulgada neste ciclo; as regras vigentes no código são documentadas conforme `RGN-001` e `RGN-002`.
- **Justificativa da decisão:** Para que um mantenedor compreenda o sistema ponta a ponta, todas as regras e exceções embutidas no código precisam estar documentadas como estado atual, sem alterá-las.

### DOS-025 — Licenciamento das dependências versus licença declarada

- **Natureza:** DELIBERACAO_POLITICA_NEGOCIO
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar a alteração da licença do repositório ou a substituição de pacotes, registrando na seção de divergências conhecidas que o manifesto principal declara licença permissiva enquanto três pacotes institucionais instalados utilizam licença copyleft.
- **Condicionantes do decisor:** É vedado alterar o campo de licença no manifesto do projeto nesta rodada.
- **Vedações (opções rejeitadas):** [A] Alterar a declaração de licença do projeto nesta rodada; [B] Substituir as bibliotecas institucionais; [C] Isolar as bibliotecas em serviço apartado.
- **Impacto normativo:** Nenhuma decisão jurídica promulgada neste ciclo; o fato observado é catalogado conforme `RGN-002`.
- **Justificativa da decisão:** A alteração de licenciamento exige deliberação jurídica própria e modificação de manifesto, ficando apenas registrada como divergência conhecida na documentação.

### DOS-026 — Nível de acessibilidade, idioma e padrão de interface

- **Natureza:** DELIBERACAO_POLITICA_NEGOCIO
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar a definição de metas de reforma visual e de internacionalização, documentando o estado atual da interface, a configuração de idioma padrão em inglês na aplicação e o comportamento observado nas telas e menus.
- **Condicionantes do decisor:** Catalogar as limitações de acessibilidade, responsividade e idioma observadas na seção de divergências conhecidas, sem modificar folhas de estilo, arquivos de configuração ou modelos de visualização.
- **Vedações (opções rejeitadas):** [A] Executar correções pontuais de nível básico de acessibilidade nesta rodada; [B] Implementar padrão único de componentes, tradução para português e diálogos acessíveis nesta rodada; [C] Implantar suíte contínua de testes assistivos nesta rodada.
- **Impacto normativo:** Nenhuma regra prescritiva de interface promulgada neste ciclo; o estado observado é documentado conforme `RGN-001` e `RGN-002`.
- **Justificativa da decisão:** Mudanças de interface e de configuração de idioma alteram a aplicação e estão fora do escopo documental.

### DOS-027 — Visibilidade de registros do otimizador, comparações e escopo do Observador

- **Natureza:** DELIBERACAO_POLITICA_NEGOCIO
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar alterações nas permissões de visualização de histórico do otimizador e de relatórios de comparação, documentando que ambos os controladores permitem acesso apenas aos perfis Administrador e Observador (bloqueando o Operador), que o perfil Observador visualiza elementos de interface cujas ações de escrita são bloqueadas no servidor e que o formulário de edição de observações não verifica papel.
- **Condicionantes do decisor:** Retratar fielmente a matriz de permissões por rota e tela no documento canônico e listar as discrepâncias na seção de divergências conhecidas.
- **Vedações (opções rejeitadas):** [A] Alterar os controladores para liberar a consulta do próprio semestre ao Operador e fechar a edição de observações nesta rodada; [B] Promulgar a restrição atual como política definitiva; [C] Liberar acesso irrestrito de histórico ao Operador nesta rodada.
- **Impacto normativo:** Nenhuma regra prescritiva promulgada neste ciclo; o comportamento observado é documentado conforme `RGN-001` e `RGN-002`.
- **Justificativa da decisão:** A matriz de autorização deve ser documentada exatamente como o código a aplica hoje, sem alterar controladores ou visões.

### DOS-028 — Deriva documental entre documentação e código (proposta as-is)

- **Natureza:** CORRECAO_TECNICA_UNANIME
- **Resolução:** APROVADA
- **Escolha vencedora:** Criar o documento canônico de visão do sistema descrevendo de ponta a ponta o comportamento atual observado no código-fonte, nas configurações, nas rotas, nas migrações, nas visões e nos testes, incluindo seção apartada de divergências conhecidas e inventário de fatos pendentes de confirmação de ambiente, bem como corrigir o documento principal do repositório, o guia operacional de distribuição de salas e o guia de implantação para eliminar contradições com o código real e referenciar o documento canônico.
- **Condicionantes do decisor:** Toda afirmação de comportamento deve citar evidência exata de arquivo e linha; fatos dependentes de ambiente ou integração externa não verificável devem ser marcados como pendentes de confirmação com a condição exata faltante; a seção de divergências conhecidas não deve propor correções; nenhum arquivo de código-fonte, configuração, migração, semeador, rota, visão ou teste pode ser alterado; o dicionário de siglas e os artefatos de auditoria devem ser integralmente preservados.
- **Vedações (opções rejeitadas):** Manter a documentação existente com afirmações que contradizem o código real; transformar a documentação em especificação prescritiva de como o sistema deveria ser; alterar qualquer arquivo executável do projeto.
- **Impacto normativo:** Cria `INV-001`, `RGN-001`, `RGN-002`, `DTC-001` e `CTN-001`.
- **Justificativa da decisão:** Atende integralmente ao objetivo definido pelo decisor e pela proposta ativa de estabelecer uma linha de base documental verdadeira, completa e verificável do sistema no estado atual.

### DOS-029 — Higiene de rotas mortas e filtros frágeis

- **Natureza:** CORRECAO_TECNICA_UNANIME
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar a correção no código das rotas quebradas e do filtro booleano, catalogando na seção de divergências conhecidas a rota de busca de turmas que aponta para método inexistente, a rota de vínculo de informações de curso que contém caractere de chave excedente no caminho e a listagem de turmas internas que compara coluna booleana com texto em português.
- **Condicionantes do decisor:** É vedado editar o arquivo de rotas web ou o controlador de turmas nesta rodada.
- **Vedações (opções rejeitadas):** Remoção ou correção das rotas e substituição do filtro no controlador nesta rodada.
- **Impacto normativo:** Nenhum preceito de alteração de código promulgado neste ciclo; os itens são catalogados conforme `RGN-002`.
- **Justificativa da decisão:** Embora sejam defeitos objetivos no código, o escopo desta rodada veda alterações em rotas e controladores, exigindo que sejam apenas documentados em divergências conhecidas.

### DOS-030 — Correções objetivas de acessibilidade

- **Natureza:** CORRECAO_TECNICA_UNANIME
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar a edição dos modelos de visualização para correção de rótulos, identificadores duplicados, cabeçalhos de tabela e atributo de idioma, registrando esses pontos na seção de divergências conhecidas do documento canônico.
- **Condicionantes do decisor:** É vedado alterar qualquer arquivo de visualização nesta rodada.
- **Vedações (opções rejeitadas):** Alteração direta dos arquivos de visualização e do leiaute mestre nesta rodada.
- **Impacto normativo:** Nenhum preceito de alteração de interface promulgado neste ciclo; os fatos observados são catalogados conforme `RGN-002`.
- **Justificativa da decisão:** A proposta ativa proíbe expressamente a alteração de visões nesta rodada documental.

### DOS-031 — Confirmação de ações destrutivas e trava de duplo envio

- **Natureza:** CORRECAO_TECNICA_UNANIME
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar a inclusão de diálogos de confirmação, travas de submissão duplicada e reaproveitamento de valores preenchidos nos formulários, descrevendo o comportamento atual das telas e registrando a ausência dessas proteções na seção de divergências conhecidas.
- **Condicionantes do decisor:** É vedado alterar formulários e scripts de interface nesta rodada.
- **Vedações (opções rejeitadas):** Modificação dos modelos de visualização de salas, turmas externas, períodos letivos e observações nesta rodada.
- **Impacto normativo:** Nenhum preceito de alteração de interface promulgado neste ciclo; o comportamento atual é documentado conforme `RGN-001` e `RGN-002`.
- **Justificativa da decisão:** A adição de confirmações e travas de formulário constitui mudança de comportamento de interface fora do escopo documental.

### DOS-032 — Dados pessoais em artefatos locais

- **Natureza:** CORRECAO_TECNICA_UNANIME
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar intervenções em diretórios temporários e regras de exclusão do controle de versão, mantendo as alterações do ciclo estritamente circunscritas aos quatro arquivos de documentação autorizados e registrando a observação na seção de divergências conhecidas.
- **Condicionantes do decisor:** É vedado modificar arquivos fora do conjunto documental definido na proposta ativa.
- **Vedações (opções rejeitadas):** Alteração de regras de versionamento ou execução de scripts de sanitização fora do escopo documental nesta rodada.
- **Impacto normativo:** Nenhum preceito de alteração de repositório fora da documentação promulgado neste ciclo.
- **Justificativa da decisão:** O ciclo restringe estritamente os artefatos tocados aos documentos especificados na proposta ativa.

### DOS-033 — Testes frágeis, tautológicos e fluxos críticos sem cobertura

- **Natureza:** CORRECAO_TECNICA_UNANIME
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar qualquer alteração na suíte de testes automatizados, documentando detalhadamente na seção de testes e verificação e na seção de divergências conhecidas o que a suíte atual cobre, a chamada a método auxiliar inexistente no teste de fluxo de distribuição, o teste de migração com asserção tautológica e a relação de fluxos operacionais que não possuem teste automatizado.
- **Condicionantes do decisor:** É vedado criar, editar ou remover arquivos de teste nesta rodada.
- **Vedações (opções rejeitadas):** Correção do método ausente, substituição de asserções tautológicas, remoção de teste de exemplo e criação de novos testes nesta rodada.
- **Impacto normativo:** Nenhum preceito de alteração de testes promulgado neste ciclo; o retrato da suíte subordina-se a `RGN-001` e `RGN-002`.
- **Justificativa da decisão:** A proposta ativa veda criar ou alterar testes e exige documentar fielmente o estado atual da verificação automatizada.

### DOS-034 — Mensagens de validação, erros junto aos campos e datas civis em formulários

- **Natureza:** CORRECAO_TECNICA_UNANIME
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar mudanças na exibição de mensagens de validação e na representação de datas civis, documentando como as datas de início e fim de turma e a data máxima de reserva são convertidas e armazenadas hoje em colunas de carimbo de tempo, bem como a exibição global de erros de validação no leiaute principal.
- **Condicionantes do decisor:** É vedado alterar modelos, requisições de formulário, configurações de idioma ou visões nesta rodada.
- **Vedações (opções rejeitadas):** Tradução de catálogos de validação, exibição de erros por campo e alteração de tipos de coluna ou conversores de data nesta rodada.
- **Impacto normativo:** Nenhum preceito de alteração de código promulgado neste ciclo; o comportamento observado é documentado conforme `RGN-001` e `RGN-002`.
- **Justificativa da decisão:** A documentação deve descrever o formato e o tratamento de datas e validações exatamente como operam no código vigente.

### DOS-035 — Exclusão em lote sem tratamento de fusão

- **Natureza:** CORRECAO_TECNICA_UNANIME
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar a alteração do método de exclusão em lote de turmas, documentando no fluxo de gestão de turmas e na seção de divergências conhecidas que a exclusão unitária desfaz ou reatribui o mestre da dobradinha antes de remover a turma, enquanto a exclusão em lote remove apenas os vínculos nas tabelas de ligação e executa a exclusão direta sem tratar a dobradinha.
- **Condicionantes do decisor:** É vedado alterar o controlador de turmas nesta rodada.
- **Vedações (opções rejeitadas):** Alteração do método de exclusão em lote no controlador de turmas nesta rodada.
- **Impacto normativo:** Nenhum preceito de alteração de controlador promulgado neste ciclo; a diferença de comportamento é catalogada conforme `RGN-001` e `RGN-002`.
- **Justificativa da decisão:** A diferença entre a exclusão unitária e a exclusão em lote é um fato relevante do sistema atual que deve ser documentado sem modificar o código-fonte.

### DOS-036 — Higiene de configuração e ambiente

- **Natureza:** CORRECAO_TECNICA_UNANIME
- **Resolução:** ADIADA
- **Escolha vencedora:** Adiar modificações em arquivos de exemplo de variáveis de ambiente, configuração de processos e servidor web, documentando as variáveis efetivamente lidas pela aplicação e registrando na seção de divergências conhecidas as diferenças entre o arquivo de exemplo, a pilha de contêineres, o exemplo antigo de supervisor e o código real.
- **Condicionantes do decisor:** É vedado editar ou remover arquivos de configuração de ambiente, exemplo de supervisor ou configurações de contêiner nesta rodada.
- **Vedações (opções rejeitadas):** Edição do arquivo de exemplo de variáveis, remoção do arquivo de exemplo de supervisor e alteração de configurações de servidor web nesta rodada.
- **Impacto normativo:** Nenhum preceito de alteração de arquivos de configuração promulgado neste ciclo; as divergências são catalogadas conforme `RGN-001` e `RGN-002`.
- **Justificativa da decisão:** O escopo documental proíbe tocar em arquivos de configuração e infraestrutura, exigindo apenas que suas características e discrepâncias sejam documentadas.

### Itens fora de escopo

Encontram-se formalmente adiados e fora do escopo de implementação desta rodada todos os itens que implicam alteração de código-fonte, banco de dados, configuração, infraestrutura, interface ou testes: `DOS-001`, `DOS-002`, `DOS-003`, `DOS-004`, `DOS-005`, `DOS-006`, `DOS-007`, `DOS-008`, `DOS-009`, `DOS-010`, `DOS-011`, `DOS-012`, `DOS-013`, `DOS-014`, `DOS-015`, `DOS-016`, `DOS-017`, `DOS-018`, `DOS-019`, `DOS-020`, `DOS-021`, `DOS-022`, `DOS-023`, `DOS-024`, `DOS-025`, `DOS-026`, `DOS-027`, `DOS-029`, `DOS-030`, `DOS-031`, `DOS-032`, `DOS-033`, `DOS-034`, `DOS-035` e `DOS-036`. O planejador técnico deve tratar os fatos observados nesses itens exclusivamente como matéria descritiva do estado atual e de catalogação na seção de divergências conhecidas dentro da execução de `DOS-028`.

### Vedações do ciclo

1. É estritamente proibido alterar qualquer arquivo de código-fonte da aplicação, incluindo controladores, trabalhos em fila, serviços, modelos, comandos de console, filtros de requisição, validações de formulário e provedores.
2. É estritamente proibido criar, editar ou remover migrações de banco de dados, semeadores, fábricas de modelos ou arquivos de configuração da aplicação e de contêineres.
3. É estritamente proibido alterar arquivos de rotas, modelos de visualização, folhas de estilo, scripts de interface ou arquivos da suíte de testes automatizados.
4. É estritamente proibido remover, renomear ou alterar o dicionário canônico de siglas e os relatórios e dossiês de auditoria existentes.
5. É estritamente proibido redigir prescrições, recomendações de melhoria ou especificações de comportamento futuro como se fossem regras vigentes ou comportamento observado do sistema.

## 3. Delta Normativo do Ciclo 01

### 3.1 Novas regras criadas neste ciclo

### INV-001 — Preservação Integral do Comportamento Executável na Rodada Documental

- **Cláusula Pétrea:** Sim
- **Vigência:** Ativa (Criada no Ciclo 1)
- **Enunciado:** ENQUANTO vigorar o escopo exclusivamente documental de retrato do estado atual do sistema, O SISTEMA NÃO DEVE sofrer modificações em código-fonte, arquivos de configuração, migrações de banco de dados, semeadores, rotas, modelos de visualização ou suíte de testes automatizados, restringindo-se todas as intervenções à produção e à retificação de artefatos documentais descritivos.
- **DOS de origem:** `DOS-028`

### RGN-001 — Prevalência do Código-Fonte Vigente e Evidência Rastreável na Documentação

- **Cláusula Pétrea:** Sim
- **Vigência:** Ativa (Criada no Ciclo 1)
- **Enunciado:** QUANDO houver divergência entre a documentação preexistente e o comportamento efetivamente executado pelo código-fonte vigente, O SISTEMA DEVE ter sua documentação retificada para refletir fielmente o comportamento observado no código, acompanhada de referência exata de arquivo e linha e de marcação explícita de confirmação pendente para todo aspecto que dependa de ambiente externo não verificável estaticamente.
- **DOS de origem:** `DOS-028`

### RGN-002 — Segregação Descritiva das Divergências Conhecidas e Decisões Pendentes

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 1)
- **Enunciado:** QUANDO forem constatados defeitos, comportamentos contraditórios, rotas inalcançáveis, métodos ausentes, parâmetros de configuração ignorados ou diferenças entre ambientes no estado atual, O SISTEMA DEVE tê-los catalogados em seção apartada de divergências conhecidas no documento canônico de visão do sistema, relatando estritamente o comportamento executado hoje sem prescrever correções, melhorias ou regras futuras.
- **DOS de origem:** `DOS-028`

### DTC-001 — Unicidade da Fonte Documental Canônica e Alinhamento dos Guias Operacionais

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 1)
- **Enunciado:** QUANDO a descrição integral do comportamento atual for consolidada no documento canônico de visão do sistema, O SISTEMA DEVE manter o documento de apresentação principal do repositório, o guia de operação de distribuição de salas e o guia de implantação isentos de contradições factuais entre si e com remissão explícita ao documento canônico.
- **DOS de origem:** `DOS-028`

### CTN-001 — Verificação de Fidelidade Descritiva, Isolamento de Divergências e Imutabilidade Executável

- **Cláusula Pétrea:** Não
- **Vigência:** Ativa (Criada no Ciclo 1)
- **Enunciado:** QUANDO os artefatos documentais do ciclo forem auditados, O SISTEMA DEVE comprovar cobertura completa do escopo descritivo com evidências de arquivo e linha, presença de seção apartada de divergências conhecidas e de inventário de fatos pendentes de confirmação, bem como ausência absoluta de alterações em arquivos executáveis.
- **Vinculação:** `INV-001`, `RGN-001`, `RGN-002`, `DTC-001`
- **Dado:** O código-fonte vigente do sistema de alocação de salas e os documentos de apresentação, operação e implantação existentes no repositório.
- **Quando:** A documentação descritiva do estado atual for consolidada e confrontada com a árvore de código-fonte e de configuração.
- **Então:** O documento canônico de visão do sistema e os três documentos existentes retratam com exatidão o comportamento observado com indicação de arquivo e linha, isolam as divergências conhecidas e os itens pendentes de confirmação sem propor alterações no projeto, e nenhum arquivo de código, configuração, migração, visão ou teste apresenta modificação.
- **DOS de origem:** `DOS-028`

### 3.2 Regras de ciclos anteriores alteradas neste ciclo

### 3.3 Regras de ciclos anteriores revogadas neste ciclo

### 3.4 Riscos residuais aceitos neste ciclo

Nenhum risco residual aceito neste ciclo.

## 4. Escopo Obrigatório para o Planejador Técnico

| DOS | Natureza | Título | RGN/INV/DTC/CTN vinculados | Evidência / arquivo central |
|---|---|---|---|---|
| `DOS-028` | CORRECAO_TECNICA_UNANIME | Escopo aprovado | CTN-001, DTC-001, INV-001, RGN-001, RGN-002 | `README.md`, `docs/operacao-distribuicao-salas.md`, `docs/deploy/README.md`, `docs/visao-do-sistema.md` |

## 5. Fora de Escopo e Vedações do Ciclo

- **DOS-001** — `ADIADA`. Reativação imediata do cabeçalho de autenticação em comparação de tempo constante; implementação de assinatura criptográfica do corpo da requisição ou autenticação mútua na camada de transporte nesta rodada.
- **DOS-002** — `ADIADA`. Persistência do estado de execução em tabela durável com índice por identificador de trabalho e chave de idempotência; adoção de armazenamento compartilhado externo com persistência nesta rodada.
- **DOS-003** — `ADIADA`. [A] Validar sempre no servidor e rejeitar conflitos; [B] Permitir exceção explícita mediante justificativa auditável; [C] Promulgar como regra definitiva a validação exclusiva na etapa de reserva.
- **DOS-004** — `ADIADA`. [A] Restringir a restauração apenas ao semestre corrente; [B] Tratar o registro como estado datado vinculado ao seu próprio semestre com limpeza de turmas ausentes; [C] Implementar restauração parcial com relatório de divergências.
- **DOS-005** — `ADIADA`. Atualização imediata de pacotes com alertas de segurança e migração faseada de versão da linguagem e do arcabouço; manutenção formal com aplicação de correções retroativas nesta rodada.
- **DOS-006** — `ADIADA`. Adoção de fluxo automatizado bloqueante em propostas de mudança com auditoria de dependências e execução de testes; execução parcial apenas no ramo principal nesta rodada.
- **DOS-007** — `ADIADA`. Padronização imediata em MariaDB com correção de fábricas e testes; adoção de matriz dupla de execução nesta rodada.
- **DOS-008** — `ADIADA`. Migração para armazenamento distribuído com travas atômicas, separação de filas e remoção de migrações da inicialização; reconfiguração do processo trabalhador nesta rodada.
- **DOS-009** — `ADIADA`. [A] Alterar ambos os motores para ignorar integralmente turmas com sala atribuída; [B] Permitir que os motores sobrescrevam livremente para revisão posterior; [C] Criar marcação explícita de fixação de sala na interface.
- **DOS-010** — `ADIADA`. [A] Persistir média somada ao desvio-padrão em campo único; [B] Persistir e utilizar apenas a média simples em todos os fluxos; [C] Criar novos campos distintos no banco de dados nesta rodada.
- **DOS-011** — `ADIADA`. Aplicação de grupo de autenticação nas rotas internas com políticas por recurso; criação de auxiliar centralizado de verificação nesta rodada.
- **DOS-012** — `ADIADA`. [A] Alterar o controlador para permitir que o Operador realize reservas; [B] Remover a permissão do semeador de banco de dados nesta rodada; [C] Criar permissões granulares por modalidade de reserva.
- **DOS-013** — `ADIADA`. [A] Migrar definitivamente o código para o serviço oficial e remover o legado; [B] Alterar o fluxo legado para utilizar conta dedicada com trilha de auditoria; [C] Implementar chaveamento auditado entre os dois fluxos nesta rodada.
- **DOS-014** — `ADIADA`. [A] Implementar tabela de retenção, tarefa diária de expurgo e mascaramento em logs; [B] Configurar tempo de vida automático no gerenciador de banco de dados; [C] Anonimizar o histórico operacional nesta rodada.
- **DOS-015** — `ADIADA`. [A] Remover nome e endereço eletrônico dos campos livres e criar fluxos de atendimento ao titular; [B] Manter apenas o nome em campo restrito; [C] Formalizar aviso de privacidade na interface nesta rodada.
- **DOS-016** — `ADIADA`. [A] Implementar exclusão lógica e arquivamento; [B] Substituir cascata por bloqueio de exclusão nas migrações; [C] Alterar controladores de exclusão nesta rodada.
- **DOS-017** — `ADIADA`. Criação de chave estrangeira com anulação automática, deduplicação de tabelas de ligação e transações por registro; bloqueio de exclusão por chave estrangeira restritiva nesta rodada.
- **DOS-018** — `ADIADA`. Implementação de paginação completa, renovação automática de sessão no laço de repetição e validação de pertencimento de identificadores; congelamento formal de contrato via código nesta rodada.
- **DOS-019** — `ADIADA`. Extração de serviço único de aplicação de alocação e separação de camadas de domínio e integração; extração parcial de clientes HTTP nesta rodada.
- **DOS-020** — `ADIADA`. Reescrita de verificação de conflitos em linguagem de consulta estruturada com índices, paginação e tetos de processamento; adição de cache de período letivo no código nesta rodada.
- **DOS-021** — `ADIADA`. Instrumentação de rastreamento distribuído, correlação de requisições, alertas automatizados e rotina de verificação de tempo limite; alteração do formato de saída de logs nesta rodada.
- **DOS-022** — `ADIADA`. [A] Formalizar delegação integral à infraestrutura sem ressalvas; [B] Implementar agendamento automatizado de cópia externa e testes de restauração nesta rodada; [C] Contratar ou integrar solução gerenciada de recuperação de desastres nesta rodada.
- **DOS-023** — `ADIADA`. [A] Alterar os controladores de edição para exigir autenticação nesta rodada; [B] Exigir autenticação em todas as rotas de consulta de horários; [C] Ocultar nomes de docentes nas visualizações públicas nesta rodada.
- **DOS-024** — `ADIADA`. [A] Mover as regras para configuração unificada entre os motores nesta rodada; [B] Promulgar as exceções atuais como política normativa imutável; [C] Implementar controle de vigência com data de expiração no código.
- **DOS-025** — `ADIADA`. [A] Alterar a declaração de licença do projeto nesta rodada; [B] Substituir as bibliotecas institucionais; [C] Isolar as bibliotecas em serviço apartado.
- **DOS-026** — `ADIADA`. [A] Executar correções pontuais de nível básico de acessibilidade nesta rodada; [B] Implementar padrão único de componentes, tradução para português e diálogos acessíveis nesta rodada; [C] Implantar suíte contínua de testes assistivos nesta rodada.
- **DOS-027** — `ADIADA`. [A] Alterar os controladores para liberar a consulta do próprio semestre ao Operador e fechar a edição de observações nesta rodada; [B] Promulgar a restrição atual como política definitiva; [C] Liberar acesso irrestrito de histórico ao Operador nesta rodada.
- **DOS-029** — `ADIADA`. Remoção ou correção das rotas e substituição do filtro no controlador nesta rodada.
- **DOS-030** — `ADIADA`. Alteração direta dos arquivos de visualização e do leiaute mestre nesta rodada.
- **DOS-031** — `ADIADA`. Modificação dos modelos de visualização de salas, turmas externas, períodos letivos e observações nesta rodada.
- **DOS-032** — `ADIADA`. Alteração de regras de versionamento ou execução de scripts de sanitização fora do escopo documental nesta rodada.
- **DOS-033** — `ADIADA`. Correção do método ausente, substituição de asserções tautológicas, remoção de teste de exemplo e criação de novos testes nesta rodada.
- **DOS-034** — `ADIADA`. Tradução de catálogos de validação, exibição de erros por campo e alteração de tipos de coluna ou conversores de data nesta rodada.
- **DOS-035** — `ADIADA`. Alteração do método de exclusão em lote no controlador de turmas nesta rodada.
- **DOS-036** — `ADIADA`. Edição do arquivo de exemplo de variáveis, remoção do arquivo de exemplo de supervisor e alteração de configurações de servidor web nesta rodada.
- Nenhuma norma revogada neste ciclo.
