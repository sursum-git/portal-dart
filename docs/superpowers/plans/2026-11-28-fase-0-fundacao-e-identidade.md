# Fase 0 — Fundação e identidade visual — Plano de Implementação

> **Para execução assistida:** use desenvolvimento orientado a tarefas; os passos usam checkbox (`- [ ]`) para acompanhamento.

**Objetivo:** Criar a base reproduzível da nova plataforma, com observabilidade inicial e design system Flutter parametrizável. O inventário comercial será iniciado somente na Fase 8, após o aceite conjunto das Fases 0 a 7.

**Arquitetura:** Um monorepo separa o backend Symfony do workspace Flutter, mantendo contratos OpenAPI e infraestrutura de desenvolvimento versionados. O design system é um pacote Flutter compartilhado; o backend entrega somente configurações de tema validadas e versionadas, nunca código visual executável.

**Stack:** PHP/Symfony/API Platform, PostgreSQL, Valkey, Docker Compose, Flutter/Dart, OpenAPI, PHPUnit, Dart test, análise estática e CI.

**Especificação:** `docs/plano-diretor-core-e-regras-de-negocio.md` e `docs/superpowers/plans/2026-11-28-roteiro-mestre-migracao-core.md`.

## Restrições globais

- Classes, módulos, tabelas, campos, serviços e eventos próprios usam nomenclatura em português.
- A arquitetura é monólito modular; não introduzir microsserviços ou Kubernetes.
- PostgreSQL é fonte permanente; Valkey não armazena a única cópia de dado de negócio.
- JWT protege APIs após a Fase 1; esta fase expõe somente diagnóstico sem dados empresariais.
- Frontend usa tokens semânticos, sem valores visuais fixos espalhados nos componentes.
- Configuração visual é validada, versionada, publicável e reversível; ela não executa código remoto.
- Toda evidência e decisão da fase é registrada antes do aceite humano.

## Foco de revisão

- Configuração de tema com cor inválida, contraste insuficiente ou token desconhecido deve ser rejeitada antes de publicação — cobrir na Tarefa 6.
- Reversão de tema deve restaurar exatamente a versão anterior em todos os clientes, sem cache misturar versões — cobrir na Tarefa 7.
- Serviço persistente não pode reutilizar identificador de correlação de outra requisição — cobrir na Tarefa 4.
- Ambiente iniciado do zero deve falhar claramente se variável obrigatória estiver ausente, sem usar valor inseguro — cobrir na Tarefa 2.
- O modelo de inventário não pode declarar uma regra do legado como nova melhoria sem classificação explícita — sua aplicação fica reservada à Fase 8.

## Estrutura de arquivos prevista

| Caminho | Responsabilidade |
|---|---|
| `docker-compose.yml` | Serviços locais e redes do ambiente. |
| `backend/` | Aplicação Symfony modular, migrações, contratos e testes PHP. |
| `backend/src/Core/Diagnostico/` | Endpoint de saúde e contexto mínimo de correlação. |
| `backend/src/Core/IdentidadeVisual/` | Modelo, validação, versão e publicação de temas. |
| `backend/config/packages/` | Configuração de framework, logs e API. |
| `backend/tests/` | Testes de unidade, integração e contrato do backend. |
| `frontend/pubspec.yaml` | Workspace Flutter e dependências compartilhadas. |
| `frontend/packages/componentes_visuais/` | Tokens, tema e componentes visuais reutilizáveis. |
| `frontend/apps/administracao/` | Pré-visualização e administração inicial de tema. |
| `contratos/openapi/` | Contratos versionados gerados/validados da API. |
| `docs/migracao/inventario-legado.md` | Modelo reservado para o levantamento funcional da Fase 8. |
| `.github/workflows/validacao.yml` | Pipeline de formatação, análise e testes. |

---

### Tarefa 1: Criar o esqueleto versionado do monorepo

**Arquivos:**

- Criar: `.gitignore`, `README.md`, `docker-compose.yml`, `backend/`, `frontend/`, `contratos/openapi/.gitkeep`, `docs/migracao/inventario-legado.md`.
- Criar: `docs/adr/ADR-001-fronteiras-do-monorepo.md`.

**Consome:** nenhuma tarefa anterior.

**Produz:** estrutura raiz e convenções que as tarefas seguintes usam.

- [ ] **Passo 1: Criar o teste de estrutura `backend/tests/Arquitetura/EstruturaProjetoTest.php`**

Verificar a presença dos diretórios `backend`, `frontend`, `contratos/openapi` e `docs/migracao`.

- [ ] **Passo 2: Executar o teste e confirmar que falha**

Executar: `docker compose run --rm backend php bin/phpunit tests/Arquitetura/EstruturaProjetoTest.php`  
Esperado: falha porque a aplicação e a estrutura ainda não existem.

- [ ] **Passo 3: Criar a estrutura e registrar ADR-001**

O ADR decide que o repositório é um monorepo com aplicações independentes e contratos compartilhados; não cria bibliotecas de domínio sem consumidor real.

- [ ] **Passo 4: Executar o teste de estrutura**

Executar: `docker compose run --rm backend php bin/phpunit tests/Arquitetura/EstruturaProjetoTest.php`  
Esperado: aprovação.

- [ ] **Passo 5: Registrar a evidência e fazer commit**

Mensagem: `chore: cria estrutura inicial do monorepo`.

### Tarefa 2: Subir ambiente local seguro e reproduzível

**Arquivos:**

- Criar: `.env.exemplo`, `backend/.env.test`, `backend/Dockerfile`, `backend/compose/entrypoint.sh`.
- Modificar: `docker-compose.yml`, `README.md`.
- Testar: `backend/tests/Infraestrutura/ConfiguracaoAmbienteTest.php`.

**Consome:** Tarefa 1.

**Produz:** comando único para iniciar PostgreSQL, Valkey e backend, com validação de variáveis obrigatórias.

- [ ] **Passo 1: Escrever `ConfiguracaoAmbienteTest::testRejeitaSegredoAusenteEmAmbienteNaoLocal()`**

Asserir que a inicialização retorna erro identificado quando `APP_SECRET` ou senha de banco não estiver definida fora do perfil local.

- [ ] **Passo 2: Executar o teste e confirmar a falha**

Executar: `docker compose run --rm backend php bin/phpunit tests/Infraestrutura/ConfiguracaoAmbienteTest.php`  
Esperado: falha até existir validador de ambiente.

- [ ] **Passo 3: Implementar `ValidadorConfiguracaoAmbiente::validar(array $variaveis): void`**

Criar em `backend/src/Core/Infraestrutura/ValidadorConfiguracaoAmbiente.php`; lançar exceção com nome da variável ausente, sem imprimir seu valor.

- [ ] **Passo 4: Configurar serviços e documentação de inicialização**

O Compose deve criar volumes locais para PostgreSQL e Valkey; o README deve listar pré-requisitos, comando de subida e comando de testes.

- [ ] **Passo 5: Executar teste e subida limpa**

Executar: `docker compose up -d --build` e `docker compose run --rm backend php bin/phpunit tests/Infraestrutura/ConfiguracaoAmbienteTest.php`.  
Esperado: serviços saudáveis e teste aprovado.

- [ ] **Passo 6: Registrar a evidência e fazer commit**

Mensagem: `chore: adiciona ambiente local reproduzivel`.

### Tarefa 3: Criar diagnóstico e contrato OpenAPI inicial

**Arquivos:**

- Criar: `backend/src/Core/Diagnostico/ControladorDiagnostico.php`, `backend/src/Core/Diagnostico/RespostaDiagnostico.php`.
- Criar: `backend/tests/Diagnostico/ControladorDiagnosticoTest.php`.
- Criar: `contratos/openapi/diagnostico.yaml`.

**Consome:** Tarefa 2.

**Produz:** `GET /api/diagnostico` sem dados empresariais, retornando situação, versão da aplicação e identificador de correlação.

- [ ] **Passo 1: Escrever `ControladorDiagnosticoTest::testRetornaDiagnosticoSemDadosSensiveis()`**

Asserir HTTP 200, chaves `situacao`, `versaoAplicacao` e `correlacao`; negar chaves de ambiente, conexão, tokens ou segredos.

- [ ] **Passo 2: Executar o teste e confirmar a falha**

Executar: `docker compose run --rm backend php bin/phpunit tests/Diagnostico/ControladorDiagnosticoTest.php`  
Esperado: rota ausente.

- [ ] **Passo 3: Implementar `ControladorDiagnostico::__invoke(): RespostaDiagnostico`**

Definir rota GET `/api/diagnostico`; `situacao` recebe `ok` somente quando a aplicação conseguir responder sem erro interno.

- [ ] **Passo 4: Publicar contrato mínimo em `contratos/openapi/diagnostico.yaml`**

Definir resposta 200 e esquema sem campos internos; validar contrato contra a rota nos testes de integração.

- [ ] **Passo 5: Executar testes de rota e contrato**

Executar: `docker compose run --rm backend php bin/phpunit tests/Diagnostico/ControladorDiagnosticoTest.php`.  
Esperado: aprovação.

- [ ] **Passo 6: Registrar a evidência e fazer commit**

Mensagem: `feat: adiciona diagnostico inicial da plataforma`.

### Tarefa 4: Implantar logs estruturados e correlação por requisição

**Arquivos:**

- Criar: `backend/src/Core/Observabilidade/GeradorCorrelacao.php`, `backend/src/Core/Observabilidade/MiddlewareCorrelacao.php`.
- Modificar: `backend/config/packages/monolog.yaml`, `backend/src/Core/Diagnostico/ControladorDiagnostico.php`.
- Testar: `backend/tests/Observabilidade/MiddlewareCorrelacaoTest.php`.

**Consome:** Tarefa 3.

**Produz:** correlação recebida ou gerada por requisição, devolvida no cabeçalho `X-Correlacao` e registrada em log estruturado.

- [ ] **Passo 1: Escrever dois testes de correlação**

`testPreservaCorrelacaoValidaDoCliente()` deve devolver o valor recebido; `testGeraNovaCorrelacaoEmCadaRequisicaoSemCabecalho()` deve provar que duas requisições não compartilham valor.

- [ ] **Passo 2: Executar os testes e confirmar a falha**

Executar: `docker compose run --rm backend php bin/phpunit tests/Observabilidade/MiddlewareCorrelacaoTest.php`  
Esperado: middleware inexistente.

- [ ] **Passo 3: Implementar `GeradorCorrelacao::gerar(): string` e `MiddlewareCorrelacao::process()`**

Aceitar somente UUID/identificador com formato previamente definido; gerar UUID v7 quando ausente ou inválido; inserir no contexto de log exclusivamente para a duração da requisição.

- [ ] **Passo 4: Adaptar o diagnóstico para devolver a correlação atual**

`RespostaDiagnostico::$correlacao` deve receber somente o valor do contexto atual.

- [ ] **Passo 5: Executar testes**

Executar: `docker compose run --rm backend php bin/phpunit tests/Observabilidade/MiddlewareCorrelacaoTest.php tests/Diagnostico/ControladorDiagnosticoTest.php`.  
Esperado: aprovação.

- [ ] **Passo 6: Registrar a evidência e fazer commit**

Mensagem: `feat: adiciona correlacao e logs estruturados`.

### Tarefa 5: Criar tokens e tema base compartilhados no Flutter

**Arquivos:**

- Criar: `frontend/packages/componentes_visuais/lib/componentes_visuais.dart`.
- Criar: `frontend/packages/componentes_visuais/lib/src/tokens_visuais.dart`, `tema_visual.dart`, `esquema_tema.dart`.
- Criar: `frontend/packages/componentes_visuais/test/tema_visual_test.dart`.
- Criar: `frontend/apps/administracao/lib/main.dart`.

**Consome:** Tarefa 1.

**Produz:** `TemaVisual` e `TokensVisuais` para construir `ThemeData` a partir de valores semânticos e aplicativo de pré-visualização inicial.

- [ ] **Passo 1: Escrever `tema_visual_test.dart`**

Testar que `TemaVisual.padrao()` fornece tokens `primaria`, `superficie`, `textoPrimario`, `acaoPerigosa`, `raioPequeno` e `raioMedio`; testar que `TemaVisual.criar(TokensVisuais)` cria `ThemeData` com a cor primária e os raios informados.

- [ ] **Passo 2: Executar o teste e confirmar a falha**

Executar: `cd frontend && flutter test packages/componentes_visuais/test/tema_visual_test.dart`  
Esperado: falha porque o pacote não existe.

- [ ] **Passo 3: Implementar `TokensVisuais` e `TemaVisual`**

`TokensVisuais` é imutável e contém cores semânticas, tipografia, espaçamentos, raios, elevação e variantes clara/escura. `TemaVisual.criar(TokensVisuais tokens) -> ThemeData` usa somente tokens semânticos.

- [ ] **Passo 4: Criar tela de pré-visualização sem regra de negócio**

Exibir botões, campo, cartão, diálogo, estado desabilitado e mensagem de erro, todos vindos do pacote compartilhado.

- [ ] **Passo 5: Executar testes Flutter**

Executar: `cd frontend && flutter test packages/componentes_visuais/test/tema_visual_test.dart`.  
Esperado: aprovação.

- [ ] **Passo 6: Registrar a evidência e fazer commit**

Mensagem: `feat: adiciona design system visual compartilhado`.

### Tarefa 6: Modelar, validar e consultar configurações de tema

**Arquivos:**

- Criar: `backend/src/Core/IdentidadeVisual/TemaVisual.php`, `VersaoTemaVisual.php`, `ValidadorTemaVisual.php`, `ControladorTemaVisual.php`.
- Criar: `backend/migrations/Version*.php` para `tema_visual` e `versao_tema_visual`.
- Criar: `backend/tests/IdentidadeVisual/ValidadorTemaVisualTest.php`, `ControladorTemaVisualTest.php`.
- Criar: `contratos/openapi/tema-visual.yaml`.

**Consome:** Tarefas 2–4.

**Produz:** tema versionado por contratante, com leitura de versão publicada e rejeição de configuração inválida.

- [ ] **Passo 1: Escrever testes de validação**

`testRejeitaTokenDesconhecido()`, `testRejeitaCorHexadecimalInvalida()`, `testRejeitaContrasteInsuficienteEntreTextoESuperficie()` e `testAceitaTemaCompletoComVersao()`.

- [ ] **Passo 2: Executar os testes e confirmar a falha**

Executar: `docker compose run --rm backend php bin/phpunit tests/IdentidadeVisual/ValidadorTemaVisualTest.php`.  
Esperado: falha porque o domínio ainda não existe.

- [ ] **Passo 3: Implementar `ValidadorTemaVisual::validar(array $tokens): array`**

Aceitar somente o catálogo de tokens definido no pacote Flutter; validar formato de cor, escala numérica de raios/espaçamentos e contraste mínimo definido pelo ADR de acessibilidade.

- [ ] **Passo 4: Implementar persistência e API de leitura**

Criar `GET /api/temas-visuais/{codigo}` para devolver somente a versão publicada e seus tokens; o código é estável e não é um identificador sequencial exposto.

- [ ] **Passo 5: Publicar `tema-visual.yaml` e executar testes de integração**

Executar: `docker compose run --rm backend php bin/phpunit tests/IdentidadeVisual/ValidadorTemaVisualTest.php tests/IdentidadeVisual/ControladorTemaVisualTest.php`.  
Esperado: aprovação.

- [ ] **Passo 6: Registrar a evidência e fazer commit**

Mensagem: `feat: adiciona configuracao validada de temas visuais`.

### Tarefa 7: Publicar, pré-visualizar e reverter tema

**Arquivos:**

- Criar: `backend/src/Core/IdentidadeVisual/ServicoPublicacaoTemaVisual.php`, `ControladorPublicacaoTemaVisual.php`.
- Criar: `backend/tests/IdentidadeVisual/ServicoPublicacaoTemaVisualTest.php`.
- Modificar: `frontend/apps/administracao/lib/main.dart`, `frontend/packages/componentes_visuais/lib/src/tema_visual.dart`.

**Consome:** Tarefas 5–6.

**Produz:** pré-visualização local de versão não publicada e publicação/reversão explícitas, preparadas para autorização da Fase 1.

- [ ] **Passo 1: Escrever testes de serviço**

`testPublicaSomenteVersaoValidada()`, `testReverterRestauraVersaoPublicadaAnterior()` e `testClienteComVersaoAntigaRecebeNovaVersaoPublicado()`.

- [ ] **Passo 2: Executar os testes e confirmar a falha**

Executar: `docker compose run --rm backend php bin/phpunit tests/IdentidadeVisual/ServicoPublicacaoTemaVisualTest.php`.  
Esperado: falha porque o serviço não existe.

- [ ] **Passo 3: Implementar `ServicoPublicacaoTemaVisual::publicar()` e `::reverter()`**

Cada publicação cria versão imutável, muda um único ponteiro de versão publicada e registra correlação/autor provisório de sistema; a autenticação de administrador será conectada na Fase 1.

- [ ] **Passo 4: Adaptar o aplicativo de administração**

Permitir carregar uma configuração de teste, visualizar seus componentes e sinalizar a versão atualmente publicada; não armazenar token de administração no aplicativo.

- [ ] **Passo 5: Executar testes backend e Flutter**

Executar: `docker compose run --rm backend php bin/phpunit tests/IdentidadeVisual/ServicoPublicacaoTemaVisualTest.php` e `cd frontend && flutter test`.  
Esperado: aprovação.

- [ ] **Passo 6: Registrar a evidência e fazer commit**

Mensagem: `feat: adiciona publicacao e reversao de temas visuais`.

### Tarefa 8: Preparar o modelo de inventário para uso na Fase 8

**Arquivos:**

- Modificar: `docs/migracao/inventario-legado.md`.
- Criar: `docs/migracao/modelo-inventario-rotina.md`, `docs/migracao/matriz-regressao-inicial.md`.
- Criar: `docs/adr/ADR-002-classificacao-de-divergencia-legado.md`.

**Consome:** Tarefa 1.

**Produz:** modelo de inventário e classificação auditável de divergências; o preenchimento e a seleção da primeira rotina ficam reservados à Fase 8.

- [ ] **Passo 1: Criar teste documental `backend/tests/Arquitetura/InventarioMigracaoTest.php`**

Asserir que cada rotina priorizada contém identificador, tela/processo atual, entradas, saídas, regra observada, integração, dados envolvidos, risco, estratégia de corte e classificação `preservar`, `defeito legado` ou `melhoria aprovada`.

- [ ] **Passo 2: Executar o teste e confirmar a falha**

Executar: `docker compose run --rm backend php bin/phpunit tests/Arquitetura/InventarioMigracaoTest.php`.  
Esperado: falha enquanto não houver inventário estruturado.

- [ ] **Passo 3: Preencher o modelo e registrar ADR-002**

O ADR define que nenhuma diferença encontrada pode ser silenciosamente “corrigida”: toda divergência recebe classificação e responsável pela decisão.

- [ ] **Passo 4: Registrar o adiamento da seleção da primeira rotina**

Registrar que o levantamento funcional e a seleção da primeira rotina comercial ocorrerão somente depois do aceite conjunto das Fases 0 a 7; não antecipar candidata nem regra comercial.

- [ ] **Passo 5: Executar o teste documental**

Executar: `docker compose run --rm backend php bin/phpunit tests/Arquitetura/InventarioMigracaoTest.php`.  
Esperado: aprovação.

- [ ] **Passo 6: Registrar a evidência e fazer commit**

Mensagem: `docs: registra inventario e regressao inicial da migracao`.

### Tarefa 9: Configurar validação contínua e consolidar evidências da fase

**Arquivos:**

- Criar: `.github/workflows/validacao.yml`, `docs/validacoes/fase-0.md`.
- Modificar: `README.md`, `docs/superpowers/plans/2026-11-28-roteiro-mestre-migracao-core.md`.

**Consome:** Tarefas 1–8.

**Produz:** pipeline de validação e checklist da Fase 0 pronto para preenchimento humano.

- [ ] **Passo 1: Escrever teste de pipeline mínimo**

Criar `backend/tests/Arquitetura/PipelineValidacaoTest.php` verificando que o workflow executa formato/análise/testes PHP, testes Flutter e validação de contrato.

- [ ] **Passo 2: Executar o teste e confirmar a falha**

Executar: `docker compose run --rm backend php bin/phpunit tests/Arquitetura/PipelineValidacaoTest.php`.  
Esperado: falha enquanto o workflow não existir.

- [ ] **Passo 3: Implementar o workflow e checklist `docs/validacoes/fase-0.md`**

O checklist contém cada caso de validação humana, resultado esperado, situação, data, responsável e link/evidência. Preencher inicialmente tudo como `Pendente`.

- [ ] **Passo 4: Executar a suíte da Fase 0 localmente**

Executar: `docker compose run --rm backend php bin/phpunit`, `cd frontend && flutter test` e o validador de OpenAPI escolhido na Tarefa 3.  
Esperado: todas as verificações aprovadas.

- [ ] **Passo 5: Atualizar o roteiro mestre**

Alterar Fase 0 para `Pronta para validação` somente quando todas as verificações técnicas forem aprovadas.

- [ ] **Passo 6: Fazer commit de encerramento técnico**

Mensagem: `chore: prepara validacao da fase zero`.

## Checklist humano da Fase 0

| ID | Validação | Resultado esperado | Situação | Evidência / observação |
|---|---|---|---|---|
| F0-V01 | Subir ambiente em cópia limpa | Backend, PostgreSQL e Valkey iniciam conforme README | Pendente | — |
| F0-V02 | Consultar diagnóstico | `GET /api/diagnostico` retorna situação e correlação, sem segredo | Pendente | — |
| F0-V03 | Conferir logs | Uma chamada gera correlação única e log estruturado correspondente | Pendente | — |
| F0-V04 | Pré-visualizar tema | Componentes exibem cores, raios e tipografia do tema de teste | Pendente | — |
| F0-V05 | Publicar tema | Cliente recarregado recebe a versão publicada sem novo build | Pendente | — |
| F0-V06 | Reverter tema | Cliente recarregado volta à versão anterior, sem mistura de tokens | Pendente | — |
| F0-V07 | Inventário e primeira migração | Não faz parte da Fase 0; será tratado na Fase 8, após o aceite conjunto das Fases 0 a 7 | Não aplicável | Decisão de sequenciamento registrada |

## Autorrevisão do plano

- Cobertura: a Fase 0 cobre fundação, observabilidade, identidade visual e evidências técnicas; o inventário comercial foi reservado à Fase 8.
- Limites: identidade, autorização, transação, offline, mensageria e IA são explicitamente reservados às fases seguintes.
- Consistência: `TokensVisuais`, `TemaVisual`, `ValidadorTemaVisual` e `ServicoPublicacaoTemaVisual` são produzidos antes de seus consumidores.
- Riscos principais: tema inválido, rollback de cache, correlação reaproveitada, ambiente inseguro e regra do legado reinterpretada possuem testes atribuídos.
- Proporção: decisões de implementação foram restritas à Fase 0; cada fase posterior receberá plano próprio antes de começar.
