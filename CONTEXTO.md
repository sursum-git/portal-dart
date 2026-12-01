# Índice de contexto do portal-dart

**Atualizado em:** 01/12/2026 (Fortaleza)
**Regra de manutenção:** todo chat/agente deste projeto deve ler este arquivo antes de trabalhar e atualizá-lo depois de qualquer mudança relevante. Ver `AGENTS.md`.

## Objetivo do projeto

Migração tecnológica incremental de um portal comercial para backend PHP 8.4, PostgreSQL, Valkey e aplicações Flutter reutilizáveis em web/mobile/desktop. As regras informadas por Tadeu são a fonte funcional; o código anterior não será copiado.

## Estado atual

| Área | Situação | Evidência principal |
|---|---|---|
| Core, fases 0 a 7 | Pronto tecnicamente e validado em conjunto | `docs/validacoes/fases-0-a-7.md` |
| Ambiente local | Docker, PostgreSQL, Valkey e backend já validados. PostgreSQL local indisponível durante a Task 3 | `scripts/iniciar-ambiente-local.ps1` |
| Testes do core | 20 testes PHP, 0 falhas; 2 testes Dart aprovados | `docs/validacoes/fases-0-a-7.md` |
| Suíte cumulativa | 223/223 testes aprovados na feature após a integração da Task 7, zero falhas e zero ignorados | [GitHub Actions #89](https://github.com/sursum-git/portal-dart/actions/runs/46727549282) |
| Tema visual | Publicação, troca automática e reversão validadas | `docs/validacoes/fase-0.md` |
| Fase 8 | Em execução; Bloco A de Cliente concluído e validado tecnicamente, com validação humana pendente | `docs/validacoes/fase-8.md` |
| Cliente — Bloco A | Tasks 1 a 9 concluídas; backend, API, Flutter, offline e smoke HTTP autenticado validados | `scripts/validar-cliente-bloco-a.ps1` e [GitHub Actions #52](https://github.com/sursum-git/portal-dart/actions/runs/46691442776) |
| Cliente — Bloco B | Tasks 1 e 2 concluídas: esquema, contrato e identificação segura dos registros do ERP | `backend/src/Comercial/Cliente/Integracao` e [GitHub Actions #64](https://github.com/sursum-git/portal-dart/actions/runs/46697273732) |
| Revisão integrada da Task 6 | PR #5 incorporado à feature no commit `51ea0c3`. Suíte pós-merge aprovada | [GitHub Actions #68](https://github.com/sursum-git/portal-dart/actions/runs/46699752060) |
| Revisão Flutter da Task 8 | Rodada 1 no [PR #7](https://github.com/sursum-git/portal-dart/pull/7), aguardando revisão independente. 249/249 JUnit. | [GitHub Actions #100](https://github.com/sursum-git/portal-dart/actions/runs/46736407694) |
| Revisão integrada da Task 7 | [PR #6](https://github.com/sursum-git/portal-dart/pull/6) incorporado a `feature/cliente-fase-8` após a quinta rodada | [Commit de merge `cbae328`](https://github.com/sursum-git/portal-dart/commit/cbae32834c3a90966d9150aecb1d653161fc6793) |
| Git local | Commit-base `9d74618`; branch isolada `feature/cliente-fase-8` | `work/portal-dart-source/.worktrees/cliente-fase-8` |
| GitHub público | Base inicial publicada na branch `main`; README automático substituído pelo README do projeto | `https://github.com/sursum-git/portal-dart` |

## Decisões permanentes

- Ordem inicial das rotinas: **1 Cliente, 2 Transportadora, 3 Produto, 4 Depósitos**.
- Cliente é um cadastro mestre por contratante, compartilhado entre empresas/unidades.
- O identificador interno é UUID e não depende do código do ERP.
- Código do ERP e situação possuem valor padrão no mestre e exceção por unidade, criada automaticamente quando o ERP divergir.
- Sincronização de Cliente é bidirecional: portal e ERP podem criar e alterar.
- Alterações concorrentes em campos diferentes podem ser combinadas; no mesmo campo geram conflito explícito, sem sobrescrita silenciosa.
- Documentos, endereços e contatos ficam separados do cadastro principal.
- Dados da Receita Federal entram como proposta; somente o que o usuário confirmar vira oficial e segue automaticamente para o ERP.
- A implementação de Cliente será dividida em três blocos verticais: cadastro; integração ERP/conflitos; Receita Federal.
- O módulo de identidade visual deve permitir mudar cores e formas sem alterar telas individualmente.
- Cliente vindo do ERP é identificado por vínculo, correlação, código da unidade e CNPJ vigente único; ambiguidade exige vínculo manual.
- Cliente é pesquisável no contratante e nasce habilitado apenas na unidade de origem.
- Situações mínimas: ativo, bloqueado, inativo e incompleto; sem exclusão física depois da integração.
- Dados com vigência possuem ações distintas de correção e substituição.
- Criação normal exige nome abreviado, razão social e unidade; CNPJ e código ERP podem ficar pendentes.
- Vários contatos da mesma finalidade podem receber; um pode ser principal.
- Sócios e CNAEs preservam histórico de vigência e consulta de origem.

## Documentos de referência rápida

- Direção geral: `docs/plano-diretor-core-e-regras-de-negocio.md`
- Roteiro da fase 8: `docs/superpowers/plans/2026-11-30-fase-8-inventario-cadastros.md`
- Desenho de Cliente: `docs/superpowers/specs/2026-11-30-cliente-design.md`
- Suíte de regressão cumulativa `docs/testes/suite-regressao.md`
- Inventário funcional de Cliente: `docs/migracao/rotinas/LEG-001-cliente.md`
- Checklist da fase 8: `docs/validacoes/fase-8.md`
- Inventário de rotinas: `docs/migracao/inventario-legado.md`
- Plano do Bloco A: `docs/superpowers/plans/2026-11-30-cliente-bloco-a-cadastro.md`
- Plano do Bloco B: `docs/superpowers/plans/2026-11-30-cliente-bloco-b-integracao-erp.md`
- Plano do Bloco C: `docs/superpowers/plans/2026-11-30-cliente-bloco-c-receita-federal.md`

## Pendências que exigem decisão de Tadeu

- Validar visualmente a lista e o formulário de Cliente antes da aprovação funcional do Bloco A.

## Ressalvas antes de produção

- O host de cada plataforma precisa entregar uma sessão autenticada pelo canal `portal/sessao` e notificar trocas/revogações em `portal/sessao/mudancas`. OAuth real ainda depende de configuração.
- OAuth real Microsoft/Google.
- Adaptadores reais de e-mail/Telegram.
- Workers persistentes para filas/outbox.
- Provedor real de IA generativa.
- Contratos e credenciais reais do ERP e do provedor de dados da Receita Federal.
- Revisão final da Task 2: tornar `Cliente::completarDados` atômico e ampliar testes de UUID inválido para contratante/unidade.
- Revisão final da Task 4: tratar espaços Unicode (como U+00A0/U+2009) no campo número como vazio.

## Última mudança

- Criada a regra permanente de continuidade entre chats em `AGENTS.md`.
- Criado este índice central.
- Consolidado o desenho funcional de Cliente para revisão e futura aprovação.
- Revisão técnica independente concluída; sete decisões funcionais foram separadas para confirmação de Tadeu.
- Tadeu confirmou as sete decisões; desenho, inventário e regressão foram atualizados e estão prontos para aprovação final.
- Tadeu aprovou o desenho completo de Cliente em 30/11/2026; planejamento técnico dos blocos A, B e C iniciado.
- Planos técnicos dos blocos A, B e C concluídos e autorrevisados: 24 tarefas e 139 passos verificáveis, todos com ciclo de teste e atualização do contexto.
- Autorrevisão fechou duas dependências: auditoria inclui origem/IP/equipamento quando disponíveis e o Bloco A reutiliza `BaseLocalSqlite` do core móvel, sem criar outra persistência local.
- Tadeu aprovou a execução com agentes independentes e exigiu suíte cumulativa, relatórios JUnit XML e GitHub Actions; isso entrou como Task 0 do Bloco A.
- Preparação para repositório público reforçou o `.gitignore`: perfis/cookies do Chrome em `.dart_tool`, arquivos `.env`, caches, worktrees e relatórios locais não serão versionados.
- Commit inicial seguro criado (`9d74618`) e worktree isolado aberto na branch `feature/cliente-fase-8`.
- Baseline PHP no worktree: 20 testes, 0 falhas. Flutter não pôde ser reexecutado pelo sandbox porque o SDK externo não permite criar o lockfile; a base Flutter já havia sido validada por Tadeu e será coberta pelo GitHub Actions.
- Criação automática do repositório público ficou bloqueada: o conector GitHub não possui operação de criar repositório, o navegador conectado está indisponível e não há GitHub CLI autenticado.
- Tadeu criou o repositório público com um README automático; a base completa foi publicada sem perda de arquivos e o README automático foi substituído pelo README correto do projeto.
- Repositório local vinculado a `https://github.com/sursum-git/portal-dart.git`; a branch pública `main` ficou em `758498f`, com os 159 arquivos e codificação UTF-8 verificada.

- Task 0 adicionou o executor de regressão e o teste JUnit em backend/tests, o script scripts/executar-suite-testes.ps1 e a validação compartilhada em .github/workflows/validacao.yml. A imagem ganhou Composer 2 e suporte a SQLite, e o PHPUnit mantém sua descoberta separada das subsuítes em formato de função.
- O lint Redocly percorre todos os YAML de contratos/openapi. Foram mantidos os contratos e desativadas somente as duas regras documentais que já falhavam por metadados implícitos. A validação estrutural e de referências permanece ativa.
- Os dois XML PHP foram lidos com zero falhas. A repetição local da suíte completa foi bloqueada pelo daemon Docker indisponível e pelo acesso ao lockfile do SDK Flutter. A conversão Flutter para JUnit foi exercitada com eventos de teste controlados.

- A revisão da Task 0 verificou a publicação atômica do PHPUnit, com exceções e XML incompleto registrados como falhas. A análise Flutter e o lint OpenAPI também passam a gerar JUnit com diagnóstico. Os cenários de revisão foram validados com o teste portátil em scripts/tests.

- O GitHub Actions da Task 0 apontou o import Material descontinuado no Flutter 3.50.1. Administração e componentes visuais migraram para material_ui ^1.1.0, com lockfiles gerados por resolução real do Dart. O novo teste de arquitetura detecta imports legados e dependências ausentes. Regressão PHP 21/21 e PHPUnit 27/27 passaram.

- A execução #5 do GitHub Actions validou a Task 0 no commit remoto `7ae8096`. O job `suite` concluiu com sucesso. Regressão PHP com 21 testes e zero falhas, PHPUnit com 27 testes e 65 asserções, três análises Flutter/Dart sem problemas e três contratos OpenAPI validados. O artefato `relatorios-junit` foi publicado e o reporter confirmou 57 aprovados, zero ignorados e zero falhas. [GitHub Actions #5](https://github.com/sursum-git/portal-dart/actions/runs/46557336366)

- A Task 1 do Bloco A adicionou as 18 tabelas de Cliente em `backend/migrations/009_criar_cliente.sql`, com UUID imutável, referências por contratante, vigência de documentos e unicidade dos endereços padrão e contatos principais. A auditoria existente passou a aceitar origem, IP, sistema operacional e equipamento opcionais.
- O contrato `contratos/openapi/clientes.yaml` define o cadastro, as unidades, os documentos, os endereços, os contatos e a consulta de catálogos. Os testes em `backend/tests/Cliente` entram na regressão existente e têm execução focada em `backend/tests/executar_cliente.php`.
- As nove migrações foram aplicadas e reaplicadas em PostgreSQL 18.3 isolado. Uma auditoria anterior foi preservada. A subsuíte de Cliente passou com 6 testes e a regressão cumulativa com 27, ambos sem falhas.
- A execução #7 do GitHub Actions validou a Task 1 no commit remoto `7b4a6a3`. O job `suite` concluiu com sucesso no PostgreSQL 17, executou a suíte cumulativa, publicou os XML JUnit e apresentou os resultados sem falhas. [GitHub Actions #7](https://github.com/sursum-git/portal-dart/actions/runs/46633583852)
- A Task 2 modelou `Cliente`, `ClienteUnidade`, `SituacaoCliente` e `DadosClienteIncompletos`. A criação normal exige UUIDs e nomes válidos; a recepção parcial nasce incompleta; o Cliente é pesquisável no contratante, habilitado por unidade e só opera onde a situação efetiva permitir. Código ERP e situação da unidade prevalecem sobre os padrões. Cada situação preserva o UUID e o código configurável do catálogo; o comportamento estável (`ativo`, `bloqueado`, `inativo` ou `incompleto`) é separado e governa a operação comercial.
- Os dez testes portáteis do domínio passaram, assim como os 20 testes do core e o teste da infraestrutura da suíte. A execução #9 do GitHub Actions validou a Task 2 no PostgreSQL 17, concluiu a suíte cumulativa, publicou os XML JUnit e apresentou os resultados sem falhas. [GitHub Actions #9](https://github.com/sursum-git/portal-dart/actions/runs/46638701951) Não há validação humana marcada como concluída.

- A Task 3 adicionou TipoDocumento, DocumentoCliente, ServicoDocumentosCliente e PeriodoSobreposto em `backend/src/Comercial/Cliente/Dominio`. O marcador # representa cada caractere do valor. Máscaras sem marcador preservam o valor integral. A entrada mascarada é armazenada pura e o padrão é aplicado em leitura. Valores especiais como ISENTO são preservados quando não se encaixam na máscara.
- A vigência é semiaberta por contratante, Cliente e tipo. Correção mantém a identidade e o período. A substituição encerra o documento anterior no início do novo quando o fim é aberto ou posterior. Se as datas forem adjacentes, conserva o instante de encerramento. Um fim anterior ao início do sucessor impede a substituição. O teste de `backend/tests/Cliente/DocumentoClienteTest.php` cobre essas regras.
- Os 24 testes de documentos passaram após a revisão. A parte portátil de Cliente teve 35 testes aprovados, o core teve 20 e a infraestrutura da suíte teve 1. O PHP não apontou erros de sintaxe. A execução #11 do GitHub Actions validou a Task 3 no PostgreSQL 17, concluiu a suíte cumulativa, publicou os XML JUnit e apresentou os resultados sem falhas. [GitHub Actions #11](https://github.com/sursum-git/portal-dart/actions/runs/46642473182) A validação humana continua pendente.

- A Task 4 modelou endereços e localidades em `backend/src/Comercial/Cliente/Dominio`. A correspondência prioriza a equivalência exata de origem/código e compara nomes normalizados, preservando a grafia oficial e todos os candidatos ambíguos. O endereço admite vários tipos e mantém um padrão por Cliente/tipo ao selecioná-lo. Correção conserva identidade e período. Substituição encerra ou encurta a vigência, aceita adjacência e recusa lacuna histórica.
- `backend/tests/Cliente/EnderecoClienteTest.php` cobre REG-CLI-015 a REG-CLI-020. Os 18 testes passaram com ICU 75.1 e no caminho portátil. Passaram também 53 testes portáteis de Cliente, 20 do core, 1 da infraestrutura da suíte e 27 do PHPUnit (65 asserções). O Dockerfile inclui ICU e a extensão `intl`. A execução #14 do GitHub Actions reconstruiu a imagem, validou a Task 4 no PostgreSQL 17, publicou os XML JUnit e terminou sem falhas. [GitHub Actions #14](https://github.com/sursum-git/portal-dart/actions/runs/46646512967) A validação humana permanece pendente.
- Durante a publicação houve implementação concorrente da Task 4 por outro chat. O commit concorrente foi preservado no histórico e a versão com 18 cenários, revisão independente e regressão 79/79 foi reconciliada por cima, sem reescrever a branch.

- A Task 5 adicionou `ContatoCliente`, `TipoContato`, `AplicativoComunicacao` e `ServicoContatosCliente`. Cada registro guarda um único meio e valor, aceita várias finalidades e aplicativos simultâneos e preserva vínculos com catálogos inativados para o histórico.
- A seleção de destinatários retorna todos os contatos vigentes da finalidade ou exige exatamente um principal quando a integração aceita somente um. A troca de principal preserva outras finalidades e aplicativos. Correção mantém identidade e vigência; substituição encerra o registro anterior e exige continuidade, novo UUID e o mesmo contratante/Cliente.
- O ciclo da Task 5 foi confirmado no GitHub Actions: o teste inicial falhou pela ausência das classes e a implementação concluiu a execução #18 com 93 testes da regressão PHP sem falhas e relatório JUnit com 129 aprovados, zero ignorados e zero falhas. [GitHub Actions #18](https://github.com/sursum-git/portal-dart/actions/runs/46657342628) A validação humana permanece pendente.
- A revisão da Task 5 ajustou a vigência em `backend/src/Comercial/Cliente/Dominio/ServicoContatosCliente.php`. A seleção de destinatários usa o mesmo instante para todo o grupo e respeita o limite da substituição. A troca de principal recusa alvos encerrados ou futuros e preserva os indicadores fora de vigência. Os quatro cenários de `backend/tests/Cliente/ContatoClienteTest.php` falharam na execução #28 e passaram na #29. A suíte passou com 104 testes PHP próprios, 27 testes PHPUnit (65 asserções) e 140 testes no JUnit, zero falhas e zero ignorados. [GitHub Actions #28](https://github.com/sursum-git/portal-dart/actions/runs/46674912304) · [GitHub Actions #29](https://github.com/sursum-git/portal-dart/actions/runs/46675639798)

- A Task 6 implementou a persistência PostgreSQL do agregado completo de Cliente, com filtro obrigatório por contratante, paginação estável, controle otimista de versão e savepoints quando a operação participa de transação externa.
- `ServicoClientes` passou a aplicar autorização por recurso e unidade e a registrar a auditoria na mesma transação, incluindo origem, IP, sistema operacional e equipamento quando disponíveis.
- Um teste de regressão reproduziu a troca de contato principal que violava temporariamente o índice único. O repositório agora remove todos os vínculos de finalidade do agregado antes de regravar o estado final, mantendo a troca atômica. A execução #26 passou com 100 testes PHP próprios, 27 testes PHPUnit (65 asserções) e relatório JUnit com 136 aprovados, zero ignorados e zero falhas. [GitHub Actions #26](https://github.com/sursum-git/portal-dart/actions/runs/46665269515) A validação humana permanece pendente.

- A Task 7 expôs a API HTTP autenticada de Cliente em `backend/public/index.php`. O Bearer JWT é validado por `ExtratorContextoAcessoHttp`, e o contexto real de usuário, contratante, unidades e permissões é carregado das tabelas de segurança.
- `ControladorClientes` implementa listagem paginada estável, consulta, criação, alteração, subcadastros, catálogos, correção e substituição. Respostas levam `X-Correlacao`, versão otimista e situação de integração; falhas são separadas em 401, 403, 404, 409 e 422 sem expor dados de outro contratante.
- O ciclo de teste confirmou primeiro seis falhas pela API ausente na execução #30. A implementação passou na execução #33 com 110 testes PHP próprios, 27 testes PHPUnit (65 asserções) e relatório JUnit com 146 aprovados, zero ignorados e zero falhas. [GitHub Actions #30](https://github.com/sursum-git/portal-dart/actions/runs/46675798283) · [GitHub Actions #33](https://github.com/sursum-git/portal-dart/actions/runs/46678664454) A validação humana permanece pendente.

- A Task 8 criou o pacote Flutter `clientes`, a lista e o formulário administrativo, os tokens visuais compartilhados e o protocolo offline com UUID, versão-base, reenvio idempotente, conflito e remoção por delta.
- O pacote `sincronizacao_offline` ganhou `BaseLocalSqlite` persistente para ambientes nativos, incluindo registros, cursor e fila após reabertura. No navegador, a fábrica mantém temporariamente `BaseLocalEmMemoria` até o adaptador WASM/IndexedDB.
- A execução #45 validou a Task 8: 110 testes PHP próprios, 27 testes PHPUnit com 65 asserções e relatório JUnit com 155 aprovados, zero ignorados e zero falhas. [GitHub Actions #45](https://github.com/sursum-git/portal-dart/actions/runs/46687286239) A validação humana visual permanece pendente.


- A Task 9 criou `scripts/validar-cliente-bloco-a.ps1` e `backend/bin/preparar-smoke-cliente.php`. O workflow agora encadeia validação integrada, suíte central e smoke HTTP autenticado de listagem, criação e consulta.
- A execução #52 concluiu o Bloco A tecnicamente no PostgreSQL 17: 110 testes PHP próprios, 27 testes PHPUnit com 69 asserções, análises/testes Flutter, contratos OpenAPI e smoke real aprovados. O JUnit registrou 156 aprovados, zero ignorados e zero falhas. [GitHub Actions #52](https://github.com/sursum-git/portal-dart/actions/runs/46691442776)
- `docs/validacoes/fase-8.md` e `docs/migracao/rotinas/LEG-001-cliente.md` marcam somente 21 casos realmente automatizados; validação humana visual, corte/rollback, Bloco B e Bloco C continuam pendentes.


- A Task 1 do Bloco B adicionou a migração `010_criar_integracao_cliente.sql` com identificação externa, inbox idempotente, versões por campo, conflitos, tentativas e configuração `observacao`/`envio`, sempre isoladas por contratante e unidade.
- O contrato `contratos/openapi/integracao-clientes.yaml` define entrada ERP, acompanhamento por Cliente, listagem e resolução explícita de conflitos, exigindo JWT, correlação e `Idempotency-Key`.
- O ciclo começou com três falhas esperadas na execução #54 e concluiu verde na #57: 113 testes PHP próprios, 27 PHPUnit com 69 asserções e JUnit com 159 aprovados, zero ignorados e zero falhas. [GitHub Actions #54](https://github.com/sursum-git/portal-dart/actions/runs/46693304188) · [GitHub Actions #57](https://github.com/sursum-git/portal-dart/actions/runs/46695100088)


- A Task 2 do Bloco B implementou `EntradaClienteErp`, o resultado `identificado`/`novo`/`ambiguo`, a porta de consulta, o repositório PDO e o serviço que respeita a ordem vínculo → correlação → código ERP por unidade → CNPJ vigente.
- Códigos iguais em unidades diferentes não se confundem; documentos encerrados não identificam; múltiplos candidatos em código ou CNPJ interrompem a busca como ambiguidade. Nome e razão social nunca são usados como chave automática.
- O teste inicial falhou pela interface ausente na execução #63. A implementação passou na #64 com 116 testes PHP próprios, 27 PHPUnit (69 asserções) e JUnit com 162 aprovados, zero ignorados e zero falhas. [GitHub Actions #63](https://github.com/sursum-git/portal-dart/actions/runs/46696457933) · [GitHub Actions #64](https://github.com/sursum-git/portal-dart/actions/runs/46697273732)

### Reconciliação da revisão da Task 6 com o Bloco A

- A revisão isolada em `10d9820` passou com 166 testes JUnit. A execução anterior do Bloco A passou com 156, incluindo o smoke HTTP. [Revisão isolada](https://github.com/sursum-git/portal-dart/actions/runs/46690388449) · [Bloco A antes da reconciliação](https://github.com/sursum-git/portal-dart/actions/runs/46691442776)
- A numeração integrada mantém 009 para o cadastro e 010 para a integração ERP. As migrações de preferências da revisão isolada (010–012) passam a 011–013, respectivamente. A 011 cria as vigências, a 012 conserva os períodos de preferência e a 013 protege a regravação de vínculos com histórico. Antes de aplicar a 013, implantar o gravador da rodada 4 em **todas** as instâncias e processos que gravam Clientes. Um gravador antigo que tente excluir um vínculo com histórico recebe SQLSTATE `55000`.
- As escolhas de contato principal e endereço padrão usam a data da consulta. Uma troca futura só passa a valer na fronteira agendada. O repositório regrava os vínculos e seus períodos na mesma transação. O teste de migração percorre o caminho de atualização a partir da 009 e reaplica os arquivos em ordem.
- O controlador e o OpenAPI encaminham situação, unidade, catálogo, preferência e subcadastros às operações versionadas. O PATCH misto confere as permissões e completa o cadastro antes da ativação, com um incremento de versão e uma auditoria. O smoke HTTP também altera o código ERP e comprova o conflito de versão vencida.
- Na base completa do Bloco A, [#56](https://github.com/sursum-git/portal-dart/actions/runs/46694379624) reproduziu cinco falhas HTTP. [#61](https://github.com/sursum-git/portal-dart/actions/runs/46696215291) reproduziu a correção indevida de preferência e a ativação prematura de um cadastro parcial. A revisão passou no [PR de validação #4](https://github.com/sursum-git/portal-dart/pull/4), execução [#62](https://github.com/sursum-git/portal-dart/actions/runs/46696436607), com 187/187 JUnit, 141 testes PHP próprios, 27 PHPUnit e 69 asserções. O smoke autenticado passou.
- Na base conjunta `23d906b`, o [PR #5](https://github.com/sursum-git/portal-dart/pull/5) passou na execução [#65](https://github.com/sursum-git/portal-dart/actions/runs/46697467666), commit `648c64c`. Foram 193/193 testes JUnit, zero falhas e zero ignorados, incluindo 147 testes PHP próprios, 27 PHPUnit com 69 asserções, Flutter, OpenAPI e smoke HTTP. A 010 do ERP e as migrações 011–013 de preferências foram aplicadas e reaplicadas pelo teste de atualização. [Relatórios JUnit](https://github.com/sursum-git/portal-dart/actions/runs/46697467666/artifacts/15513424269)
- O [PR #5](https://github.com/sursum-git/portal-dart/pull/5) foi incorporado a `feature/cliente-fase-8` no [commit `51ea0c3`](https://github.com/sursum-git/portal-dart/commit/51ea0c3c48ecbdec9d8fc24d8aa4fe891af6dff9). A [execução pós-merge #68](https://github.com/sursum-git/portal-dart/actions/runs/46699752060) confirmou 193/193 testes JUnit, zero falhas e zero ignorados, incluindo o smoke HTTP autenticado. [Relatórios JUnit](https://github.com/sursum-git/portal-dart/actions/runs/46699752060/artifacts/15515671591)

### Revisão da API de Cliente — Task 7, rodada 1

O [PR #6](https://github.com/sursum-git/portal-dart/pull/6) partiu da base integrada `7ba2883`. O commit `f58c4ea` acrescentou a cobertura antes da produção. Na [execução RED #70](https://github.com/sursum-git/portal-dart/actions/runs/46703537814), 147 dos 161 testes de regressão passaram e 14 falharam. Falharam os cenários de JWT ausente/fraco, indisponibilidade, reenvio, visibilidade e situação por unidade, histórico, 404 uniforme, correlação/metadados, tipos e origem da auditoria, além do contrato HTTP.

A migração 014 registra o resultado da escrita, as permissões efetivamente verificadas e o hash da carga, na mesma transação PostgreSQL do agregado e da auditoria. A chave é isolada por contratante, usuário, unidade e operação HTTP. A repetição revalida as permissões atuais antes de recuperar corpo, status, versão e correlação originais. A mesma chave com dados divergentes e uma operação concorrente em andamento recebem códigos 409 distintos. O registro persiste após reiniciar o processo.

A inicialização de Clientes exige `APP_SECRET` com pelo menos 32 bytes. O ambiente de teste gera um segredo aleatório. A auditoria registra a origem `api` e o par da conexão. `PROXIES_CONFIAVEIS` admite uma lista explícita de IPs exatos, separados por vírgula. Com lista vazia, o par é a origem de rede. O histórico projeta os dois instantâneos para a unidade selecionada e pagina por versão crescente. O status da integração é `conflito` para conflito aberto na unidade e `pendente` até existir confirmação completa da versão pelo ERP.

Na [execução #72](https://github.com/sursum-git/portal-dart/actions/runs/46705854424), duas conexões PostgreSQL intercalaram PATCH de mesma versão. A gravação vencedora ocorreu uma vez e a perdedora recebeu 409. A mesma execução confirmou o 403 indevido para filho ausente/alheio. O serviço conservou a negação de domínio da Task 6 e o HTTP passou a apresentar 404 uniforme. Na [execução #73](https://github.com/sursum-git/portal-dart/actions/runs/46706498479), a primeira tentativa encontrou uma URL expirada ao baixar SQLite. Na repetição, o smoke descobriu que o PHP aceitava um objeto vazio no lugar de uma lista. O decodificador agora preserva esses tipos.

O commit `4f2d9e8` passou na [execução GREEN #74](https://github.com/sursum-git/portal-dart/actions/runs/46707966066) com **209/209 JUnit**, zero falhas e zero ignorados. Foram 163 testes PHP próprios, 27 PHPUnit com 69 asserções, quatro análises Flutter/Dart e cinco contratos OpenAPI. O smoke autenticado validou instâncias reais de criação, PATCH, conflito, JSON malformado, filhos e catálogo com os esquemas das operações, recuperou a resposta original após reenvios de PATCH e de inclusão de contato e rejeitou a troca de lista por objeto. [Relatórios JUnit](https://github.com/sursum-git/portal-dart/actions/runs/46707966066/artifacts/15520402595)

### Revisão da API de Cliente — Task 7, rodada 2

A rodada partiu de `f201e6b`, com 209/209 na [execução #75](https://github.com/sursum-git/portal-dart/actions/runs/46709148622). No commit de testes `8cfec56`, a [execução RED #76](https://github.com/sursum-git/portal-dart/actions/runs/46711657451) registrou 170 testes próprios, 163 aprovados e sete falhas. A concorrência com a mesma chave já devolveu 409 enquanto a primeira transação estava aberta, recuperou a resposta original após o commit e confirmou um cadastro, uma auditoria e um recibo. As falhas foram contrato genérico, configuração de exemplo, ordem de objetos internos, 422 na preferência de contato ausente, 500 no número não finito, número em branco aceito na correção e duas consultas de conflitos para uma página com dois Clientes.

O contrato agora define correção e substituição separadas para documentos, endereços e contatos. Na correção de endereço, o servidor combina os campos recebidos com os vigentes e valida o resultado. A listagem consulta conflitos abertos de toda a página uma vez, no contratante e na unidade da consulta. O hash usa a árvore JSON antes da conversão para os modelos PHP. Objetos têm suas chaves ordenadas em todos os níveis e listas conservam a ordem. Objetos e listas vazios, números, textos, booleanos e nulos mantêm seus tipos. Números fora da faixa representável recebem erro de entrada.

O commit `5a4b054` passou na [execução GREEN #77](https://github.com/sursum-git/portal-dart/actions/runs/46712730136) com **216/216 JUnit**, zero falhas e zero ignorados. A suíte executou 170 testes PHP próprios, 27 PHPUnit com 69 asserções, Flutter, OpenAPI e smoke HTTP. O smoke aplicou 18 instâncias válidas e inválidas aos esquemas das operações, enviou coordenada fora da faixa e confirmou o replay por HTTP com objetos reordenados. O teste de duas conexões confirmou a exclusão mútua, a reprodução da resposta depois do commit e a contagem de uma linha em cada uma das três tabelas. [Relatórios JUnit](https://github.com/sursum-git/portal-dart/actions/runs/46712730136/artifacts/15522999459)

O Redocly sinaliza sobreposição textual entre a rota de documento e a de manutenção de catálogos. As rotas concretas são distintas. O documento exige UUID no primeiro segmento e usa PATCH; o catálogo começa pelo literal `catalogos`, usa PUT e restringe os nomes por enumeração. Os dois esquemas permaneceram explícitos, com a regra de lint habilitada.

#### Retenção dos recibos de escrita

A tabela `idempotencia_http_cliente` cresce com cada escrita distinta confirmada. Reenvios reutilizam a linha original. Cada linha guarda os cabeçalhos e o corpo da resposta, que podem incluir dados cadastrais. A operação deve acompanhar a quantidade por contratante, o recibo mais antigo e o espaço total, incluindo índices e armazenamento de valores grandes. O PostgreSQL informa esse espaço com `pg_total_relation_size('idempotencia_http_cliente')`.

A aplicação conserva os recibos sem vencimento automático. Antes de um expurgo, o responsável pelo contratante precisa identificar o conjunto de operações já encerradas em todos os consumidores, inclusive dispositivos offline, e definir o destino das evidências conforme sua política de retenção. Enquanto houver possibilidade de reenvio, preserve o recibo. Apagar uma linha perde a reprodução do status, corpo e correlação originais. Uma criação reenviada sem UUID explícito pode gerar outro Cliente. A exclusão definitiva do usuário ou da unidade também remove os recibos do respectivo escopo pelas chaves estrangeiras da migração 014.

### Revisão da API de Cliente — Task 7, rodada 3

A rodada partiu do HEAD `86212de`, aprovado na [execução #78](https://github.com/sursum-git/portal-dart/actions/runs/46713684956) com 216/216 JUnit. A [execução RED #79](https://github.com/sursum-git/portal-dart/actions/runs/46715909618) no commit de testes `0534b8b` registrou 174 testes próprios, 170 aprovados e quatro falhas. O HTTP aceitou uma chave desconhecida de vínculo, os inteiros fora da faixa avançaram além da leitura, os recibos não tinham versão e uma carga ambígua recuperou indevidamente a resposta histórica.

A migração 015 adiciona `versao_hash` com valor 1 para as linhas preexistentes. Os escritores atualizados gravam 2 explicitamente. Aplique a 015 e atualize todos os processos HTTP de escrita antes de liberar o tráfego que depende das garantias V2. A promoção de um recibo antigo inequívoco verifica o usuário, suas permissões atuais, o escopo e o digest. A promoção usa a mesma transação e o mesmo bloqueio da operação e preserva o status, o corpo, a correlação e a auditoria originais.

A 014 guardava apenas um hash e a resposta. A primeira implementação podia reduzir `[{}]` e `[[]]` à mesma representação. Também admitia números que já haviam perdido precisão na conversão para float. A carga original dessas linhas é irrecuperável a partir do banco. Quando o hash coincide e a representação antiga é ambígua, a API devolve 409 `recibo_legado_ambiguo` e conserva o recibo na versão 1 sem repetir a mutação. A operação precisa ser reconciliada com a correlação e o cadastro existentes antes de qualquer nova tentativa de negócio. Uma carga comprovadamente diferente recebe 409 `conflito_idempotencia`.

Na fronteira HTTP o serviço valida a sintaxe JSON e lê os literais numéricos antes de converter a árvore. Inteiros precisam caber na faixa do PHP e o valor decimal de um número fracionário deve sobreviver à conversão de ida e volta. Representações decimais equivalentes como `0.10` e `0.1` são aceitas. Os dígitos dentro de textos continuam sendo texto. Uma perda de precisão gera 422 `numero_json_invalido` antes de qualquer recibo. Os vínculos de tipos de endereço e finalidades de contato aceitam somente seus campos documentados. A correção parcial que envia bairro não nulo e estado explicitamente nulo também é inválida no contrato.

O commit de produção `89b56f1` passou na [execução GREEN #80](https://github.com/sursum-git/portal-dart/actions/runs/46716931919). O relatório cumulativo registrou 220 testes aprovados, zero falhas e zero ignorados. A execução inclui 174 testes PHP próprios, 27 casos PHPUnit com 69 asserções, a suíte Flutter, as instâncias do contrato OpenAPI e o smoke HTTP. [Relatórios JUnit](https://github.com/sursum-git/portal-dart/actions/runs/46716931919/artifacts/15526760212)

### Revisão da API de Cliente — Task 7, rodada 4

A rodada partiu de `e9f09d5`, com 220/220 na [execução #81](https://github.com/sursum-git/portal-dart/actions/runs/46718151945). Os recibos anteriores à 015 podem vir da R1 ou da R2. Em `IdempotenciaHttpCliente.php`, um hash atual corresponde inequivocamente à R2 quando a carga contém um objeto que a conversão da R1 sempre serializaria como lista, como o item de `[{}]`. Nesse caso o replay promove a linha e devolve a resposta original. O digest R1 de `[[]]` continua ambíguo para as duas formas. As duas rodadas antigas também podiam arredondar literais para o mesmo valor de ponto flutuante.

Se nenhum digest coincide e a ordem histórica das propriedades pode explicar a diferença, a API devolve 409 `legado_inconclusivo`, documentado em `contratos/openapi/clientes.yaml`. O recibo mantém a versão 1. A reconciliação usa o cadastro e a correlação da operação original. Uma divergência demonstrável continua devolvendo `conflito_idempotencia`.

Os testes em `RevisaoApiClientesTest.php` aplicam o SQL integral da 015 ao esquema 014 e reaplicam a migração sobre o recibo promovido. Conferem corpo, cabeçalhos, versão e as contagens de cadastros, auditorias e recibos. A [execução RED #83](https://github.com/sursum-git/portal-dart/actions/runs/46720958774) confirmou as duas falhas esperadas, com 175 aprovações em 177 testes PHP próprios.

O commit de produção `c614001` passou na [execução GREEN #84](https://github.com/sursum-git/portal-dart/actions/runs/46721639942) com 223/223 casos JUnit, zero falhas e zero ignorados. Os 220 casos anteriores e os três da rodada passaram, incluindo a promoção do recibo R2, a conservação do recibo R1 ambíguo e a recusa da ordem inconclusiva. [Relatórios JUnit](https://github.com/sursum-git/portal-dart/actions/runs/46721639942/artifacts/15527049430)

### Revisão da API de Cliente — Task 7, rodada 5

O smoke em `scripts/validar-cliente-bloco-a.ps1` reconstitui o hash R1 no recibo da criação autenticada, troca a ordem das propriedades internas e reenvia o POST com a mesma chave. A [execução RED #86](https://github.com/sursum-git/portal-dart/actions/runs/46724646297) do teste [`bc60344`](https://github.com/sursum-git/portal-dart/commit/bc60344347ca69e84fff68b13c24cece03acbc7a) confirmou que a operação devolvia 409 `legado_inconclusivo`, mas o esquema rejeitava o corpo HTTP. Foi a única falha entre 223 casos JUnit.

Em `contratos/openapi/clientes.yaml`, o enum de `ErroConflito.codigo` inclui `legado_inconclusivo` e conserva os seis códigos anteriores. O smoke valida o corpo recebido contra o esquema de 409 de `POST /api/clientes` e verifica que um código desconhecido continua inválido. O commit [`2d88957`](https://github.com/sursum-git/portal-dart/commit/2d88957f7723a4f088a26b30c0cbeb101f8912cd) passou na [execução GREEN #87](https://github.com/sursum-git/portal-dart/actions/runs/46725570049) com 223/223 aprovados, zero falhas e zero ignorados. [Relatórios JUnit](https://github.com/sursum-git/portal-dart/actions/runs/46725570049/artifacts/15529222483)

A [execução pós-merge #89](https://github.com/sursum-git/portal-dart/actions/runs/46727549282) validou o commit integrado `cbae328` com 223/223 casos JUnit aprovados, incluindo o smoke HTTP autenticado. [Relatórios JUnit](https://github.com/sursum-git/portal-dart/actions/runs/46727549282/artifacts/15532840887)

Para implantar, atualize todos os gravadores de Clientes antes de aplicar a 013. Aplique a 014 antes de liberar o tráfego de escrita da API. Aplique a 015 e atualize todos os processos HTTP de escrita antes de liberar o tráfego que depende das garantias de idempotência V2.

### Revisão Flutter da Task 8 — rodada 1

O [PR #7](https://github.com/sursum-git/portal-dart/pull/7) parte de `87b9a4c`. O [RED #91](https://github.com/sursum-git/portal-dart/actions/runs/46730244373) confirmou 12 falhas na suíte Flutter. O [RED #92](https://github.com/sursum-git/portal-dart/actions/runs/46730972357) confirmou que a rota de delta devolvia 404. Os testes de transporte também cobrem a perda da resposta depois da gravação e a reabertura da base.

A sessão da plataforma fornece origem, usuário, contratante, unidade, identificador de vínculo, token temporário e expiração. O vínculo permanece estável na renovação e muda a cada novo login. Sem sessão válida, o aplicativo pede login e não abre a base. SQLite e IndexedDB isolam registros, operações e cursor pela identidade completa. Uma negativa 401/403 marca o vínculo como revogado em transação local. Ao reabrir, o aplicativo verifica a marca antes de apresentar o cadastro. Somente um vínculo novo do host pode abrir outro escopo. A fila anterior continua isolada. O legado sem identidade fica fora dos escopos autenticados. Os fluxos de subcadastro aceitam os IDs dos catálogos da unidade.

A migração 016 guarda manifestos de UUID, versão e resumo da projeção em cada cursor por contratante, usuário e unidade. A retirada de um vínculo de `escopo_sincronizacao_usuario` gera remoção no delta para um registro gerenciado pelo core, preservando a consulta online ao mestre. O aplicativo atualiza o delta antes de reenviar operações. O endpoint percorre o cadastro em páginas de 200 sob uma leitura consistente. A fila preserva cargas já enviadas, encadeia versões e separa o estado local do estado do ERP. A validação visual e a ligação do provedor OAuth ao host permanecem pendentes. Antes de produção, dimensionar o custo da varredura e da retenção dos manifestos para o volume de cada contratante.

A [execução #95](https://github.com/sursum-git/portal-dart/actions/runs/46733238958) expôs a falta de projeção imediata do filho offline. A [#96](https://github.com/sursum-git/portal-dart/actions/runs/46733429652) reproduziu a ausência do tombstone ao retirar o vínculo do core. A [#97](https://github.com/sursum-git/portal-dart/actions/runs/46734249617) mostrou que o PATCH do nome também enviava campos intactos e pedia a permissão para alterar situação. O [teste isolado `b2a7e8c`](https://github.com/sursum-git/portal-dart/commit/b2a7e8c89c77ecf1b7c9facab4c8009ba1522f82) reproduziu na [#99](https://github.com/sursum-git/portal-dart/actions/runs/46735594212) a reaparição do cache ao reabrir o SQLite offline depois de 403. A esteira também conferiu a resolução efetiva dos três lockfiles e passou a exigir essas versões.

O commit [`ab62d1e`](https://github.com/sursum-git/portal-dart/commit/ab62d1eabdce52ba12152639a585c7404c497558) passou na [execução GREEN #100](https://github.com/sursum-git/portal-dart/actions/runs/46736407694) com **249/249 JUnit**, zero falhas e zero ignorados. Foram 179 testes PHP próprios, 27 PHPUnit com 69 asserções, quatro análises Flutter/Dart, testes de widget, SQLite reaberto, IndexedDB reaberto em Chrome, contratos OpenAPI e smoke HTTP autenticado. [Relatórios JUnit](https://github.com/sursum-git/portal-dart/actions/runs/46736407694/artifacts/15535277909)

## Próximo passo

Revisar de forma independente o PR #7. A validação humana da lista e do formulário continua pendente. A próxima tarefa de implementação do Bloco B é a inbox idempotente com combinação e conflito por campo.
