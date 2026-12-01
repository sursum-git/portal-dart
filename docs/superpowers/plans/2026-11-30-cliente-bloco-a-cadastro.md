# Cliente — Bloco A: Cadastro Mestre Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Entregar o cadastro de Cliente com unidade, situações, documentos, endereços, localidades, contatos, API segura, interface Flutter e suporte ao protocolo offline.

**Architecture:** O agregado `Cliente` ficará em `Portal\Comercial\Cliente`, com regras puras de domínio, repositórios PDO e serviços de aplicação protegidos pelo core. O Flutter consumirá contratos HTTP por um pacote `clientes`, mantendo operações locais por meio do pacote `sincronizacao_offline`. O bloco é concluído sem depender do ERP ou da Receita Federal.

**Tech Stack:** PHP 8.4, PostgreSQL 17, PDO, OpenAPI 3.1, Flutter 3.50, Dart 3.14, HTTP e os pacotes locais `componentes_visuais` e `sincronizacao_offline`.

**Spec:** `docs/superpowers/specs/2026-11-30-cliente-design.md`

## Global Constraints

- Classes, métodos, tabelas, campos e eventos próprios permanecem em português.
- O Cliente usa UUID interno e pertence a um `contratante`; unidades habilitam uso e guardam exceções.
- Criação normal exige nome abreviado, razão social e unidade; CNPJ e código ERP podem ficar pendentes.
- Nenhuma tabela comercial pode permitir vínculo entre contratantes diferentes.
- Dados com vigência distinguem correção auditada de substituição por novo período.
- Migrações são aditivas e rollback não apaga dados já gravados.
- A Task 8 consome a implementação persistente `BaseLocalSqlite` do trabalho de core móvel; não criar uma segunda persistência concorrente dentro do pacote `clientes`.
- A Task 0 cria a suíte central; todas as tarefas seguintes registram seus testes nela e não criam esteiras paralelas.
- Cada tarefa começa pelo teste falhando, termina com testes passando e atualiza `CONTEXTO.md`.

## Review Focus

- Tentativa de acessar ou vincular Cliente de outro contratante deve resultar em acesso negado e será exercitada na Task 6.
- Intervalos de documentos que apenas encostam são válidos; intervalos realmente sobrepostos são rejeitados na Task 3.
- Variações Unicode de localidade devem encontrar equivalência sem alterar o nome oficial; ambiguidade fica pendente na Task 4.
- Valor padrão de documento, inclusive `ISENTO`, nunca deve ser persistido e será testado na Task 3.
- Reenvio da mesma operação offline não pode duplicar Cliente ou filho e será testado na Task 8.
- Uma falha em qualquer subsuíte deve devolver código não zero e aparecer como `failure` no XML JUnit; isso será testado na Task 0.

---

## Estrutura de arquivos

- `backend/migrations/009_criar_cliente.sql`: esquema relacional do Bloco A.
- `backend/src/Comercial/Cliente/Dominio/`: entidades e regras puras.
- `backend/src/Comercial/Cliente/Aplicacao/`: comandos, serviços e controladores.
- `backend/src/Comercial/Cliente/Infraestrutura/`: repositórios PDO.
- `contratos/openapi/clientes.yaml`: contrato HTTP do cadastro.
- `frontend/packages/clientes/`: modelos, cliente HTTP, repositório local e estado de tela.
- `frontend/apps/administracao/lib/clientes/`: páginas e componentes Flutter.
- `backend/tests/Cliente/` e `frontend/packages/clientes/test/`: regressão automatizada.

### Task 0: Suíte central, relatórios JUnit e GitHub Actions

**Files:**
- Modify: `backend/Dockerfile`
- Modify: `backend/tests/apoio_core.php`
- Modify: `backend/tests/executar_core.php`
- Create: `backend/tests/executar_regressao.php`
- Create: `backend/tests/Suite/RelatorioJUnitTest.php`
- Create: `scripts/executar-suite-testes.ps1`
- Modify: `.github/workflows/validacao.yml`
- Modify: `backend/tests/Arquitetura/PipelineValidacaoTest.php`
- Modify: `.gitignore`
- Create: `docs/testes/suite-regressao.md`
- Modify: `CONTEXTO.md`

**Interfaces:**
- Produces: `SuiteCore::executar(bool $detalhado = false, ?string $arquivoJunit = null, string $nomeSuite = 'core'): int`; CLI `php tests/executar_regressao.php --grupo=todos --junit=<arquivo>`; PowerShell `.\scripts\executar-suite-testes.ps1`.
- Reports: `outputs/testes/backend-regressao.xml`, `outputs/testes/backend-phpunit.xml` e um XML JUnit por projeto Flutter com testes.

- [ ] **Step 1: Escrever o teste falhando do relatório JUnit**

`RelatorioJUnitTest.php` cria uma subsuíte com um sucesso e uma falha e exige `tests="2"`, `failures="1"`, `<failure>`, nomes escapados corretamente, código de saída `1` e criação atômica do arquivo. Uma subsuíte sem falhas deve retornar `0` e `failures="0"`.

- [ ] **Step 2: Executar e confirmar a falha**

Run: `docker compose exec -T backend php tests/executar_core.php`

Expected: FAIL porque `SuiteCore` ainda não gera JUnit.

- [ ] **Step 3: Implementar relatório e executor cumulativo**

Manter compatibilidade com `SuiteCore::executar()` existente. `executar_regressao.php` descobre os grupos `Core/Fase*Test.php`, `Suite/*Test.php` e, quando existir, `Cliente/*Test.php`; `--grupo` aceita `core`, `suite`, `cliente` ou `todos`. XML deve ser UTF-8 válido e gravado por arquivo temporário seguido de rename.

- [ ] **Step 4: Preparar a imagem de testes e o orquestrador local**

Adicionar Composer 2, `pdo_sqlite` e dependências necessárias à imagem. `executar-suite-testes.ps1` deve: iniciar serviços; aplicar migrações; instalar dependências Composer quando ausentes; rodar regressão customizada e PHPUnit com JUnit; descobrir `pubspec.yaml` sob `frontend`, rodar `flutter analyze` em todos e gerar JUnit via saída `--machine` para os que possuem diretório `test`; validar todos os contratos OpenAPI; devolver código não zero na primeira falha.

- [ ] **Step 5: Atualizar GitHub Actions e seu teste arquitetural**

O workflow executa o mesmo script em `pull_request` e `push` para `main`, publica `outputs/testes/*.xml` com `actions/upload-artifact@v4` usando `if: always()` e apresenta os XML com um reporter JUnit. `PipelineValidacaoTest.php` deve exigir o script único, upload dos relatórios e lint de todos os YAML em `contratos/openapi`.

- [ ] **Step 6: Executar a suíte completa e validar os relatórios**

Run: `.\scripts\executar-suite-testes.ps1`

Expected: exit code `0`; todos os XML existem, são parseáveis e registram zero falhas na base atual.

- [ ] **Step 7: Documentar, atualizar contexto e commit**

`docs/testes/suite-regressao.md` registra comandos local/CI, localização dos relatórios e como um novo pacote entra automaticamente na suíte.

```bash
git add backend/Dockerfile backend/tests scripts/executar-suite-testes.ps1 .github/workflows/validacao.yml .gitignore docs/testes/suite-regressao.md CONTEXTO.md
git commit -m "test: criar suite cumulativa com relatorios junit"
```

### Task 1: Esquema PostgreSQL e contrato base

**Files:**
- Create: `backend/migrations/009_criar_cliente.sql`
- Create: `backend/tests/Cliente/MigracaoClienteTest.php`
- Create: `backend/tests/Cliente/ContratoClienteTest.php`
- Create: `backend/tests/executar_cliente.php`
- Create: `contratos/openapi/clientes.yaml`
- Modify: `CONTEXTO.md`

**Interfaces:**
- Consumes: tabelas `contratante` e `unidade_organizacional` das migrações do core.
- Produces: tabelas `situacao_cliente`, `cliente`, `cliente_unidade`, `tipo_documento`, `cliente_documento`, `pais`, `estado`, `cidade`, `bairro`, `equivalencia_localidade_origem`, `tipo_endereco`, `cliente_endereco`, `cliente_endereco_tipo`, `tipo_contato`, `aplicativo_comunicacao`, `cliente_contato`, `cliente_contato_tipo` e `cliente_contato_aplicativo`; amplia `auditoria_alteracao` com origem, IP, sistema operacional e equipamento opcionais.

- [ ] **Step 1: Criar o executor e os testes falhando do esquema**

`MigracaoClienteTest.php` deve verificar as 18 tabelas, FKs compostas por `contratante_id`, UUID de Cliente, unicidade do vínculo Cliente/unidade, `CHECK` de latitude/longitude, exclusão de sobreposição em `cliente_documento` e único `padrao = true` por Cliente/tipo de endereço e por Cliente/finalidade de contato. Os vínculos de tipo carregam `cliente_id` e usam FK composta para permitir a unicidade sem perder a integridade com o registro filho.

- [ ] **Step 2: Executar o teste e confirmar a falha**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

Expected: FAIL porque `009_criar_cliente.sql` e as tabelas ainda não existem.

- [ ] **Step 3: Criar a migração aditiva**

Use `btree_gist` e `tstzrange(inicio_em, fim_em, '[)')` para impedir sobreposição de documentos do mesmo Cliente/tipo. Use índices parciais para os vínculos marcados como padrão. Todas as FKs comerciais devem incluir `contratante_id`.

- [ ] **Step 4: Escrever o contrato OpenAPI e seu teste estrutural**

`ContratoClienteTest.php` deve exigir as rotas `/api/clientes`, `/api/clientes/{id}`, sub-recursos de unidades/documentos/endereços/contatos e catálogos, além dos códigos `200`, `201`, `400`, `401`, `403`, `404` e `409`.

- [ ] **Step 5: Aplicar migrações e executar os testes**

Run: `docker compose exec -T backend php bin/migrar.php && docker compose exec -T backend php tests/executar_cliente.php`

Expected: todos os testes da Task 1 passam.

- [ ] **Step 6: Atualizar contexto e commit**

```bash
git add backend/migrations/009_criar_cliente.sql backend/tests/Cliente backend/tests/executar_cliente.php contratos/openapi/clientes.yaml CONTEXTO.md
git commit -m "feat(cliente): criar esquema e contrato do cadastro"
```

### Task 2: Domínio de Cliente, unidade e situação

**Files:**
- Create: `backend/src/Comercial/Cliente/Dominio/Cliente.php`
- Create: `backend/src/Comercial/Cliente/Dominio/ClienteUnidade.php`
- Create: `backend/src/Comercial/Cliente/Dominio/SituacaoCliente.php`
- Create: `backend/src/Comercial/Cliente/Dominio/DadosClienteIncompletos.php`
- Create: `backend/tests/Cliente/DominioClienteTest.php`
- Modify: `CONTEXTO.md`

**Interfaces:**
- Consumes: UUID, `contratante_id` e `unidade_id` válidos.
- Produces: `Cliente::criar(string $id, string $contratanteId, string $unidadeOrigemId, string $nomeAbreviado, string $razaoSocial): self`, `Cliente::receberIncompleto(...)`, `Cliente::habilitarUnidade(ClienteUnidade $vinculo): void`, `Cliente::alterarSituacao(SituacaoCliente $situacao): void` e `Cliente::podeParticiparOperacaoComercial(): bool`.

- [ ] **Step 1: Escrever testes falhando das invariantes**

Cobrir criação normal, rejeição de nomes vazios, recebimento incompleto, unidade de origem habilitada, exceção de código/situação por unidade, Cliente pesquisável porém não habilitado em outra unidade, bloqueado/inativo/incompleto impedidos e reativação permitida.

- [ ] **Step 2: Executar e confirmar falha por classes ausentes**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 3: Implementar as entidades com assinaturas definidas**

`SituacaoCliente` deve expor os códigos estáveis `ativo`, `bloqueado`, `inativo` e `incompleto`; a descrição continua vindo do catálogo persistido.

- [ ] **Step 4: Executar a regressão**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

Expected: testes do domínio passam, incluindo bloqueio de uso comercial.

- [ ] **Step 5: Atualizar contexto e commit**

```bash
git add backend/src/Comercial/Cliente/Dominio backend/tests/Cliente/DominioClienteTest.php CONTEXTO.md
git commit -m "feat(cliente): modelar cliente unidade e situacao"
```

### Task 3: Documentos, máscara e vigência

**Files:**
- Create: `backend/src/Comercial/Cliente/Dominio/TipoDocumento.php`
- Create: `backend/src/Comercial/Cliente/Dominio/DocumentoCliente.php`
- Create: `backend/src/Comercial/Cliente/Dominio/ServicoDocumentosCliente.php`
- Create: `backend/src/Comercial/Cliente/Dominio/PeriodoSobreposto.php`
- Create: `backend/tests/Cliente/DocumentoClienteTest.php`
- Modify: `CONTEXTO.md`

**Interfaces:**
- Produces: `ServicoDocumentosCliente::corrigir(DocumentoCliente $documento, string $valor): DocumentoCliente`, `::substituir(DocumentoCliente $anterior, DocumentoCliente $novo): array`, `::valorEfetivo(?DocumentoCliente $documento, TipoDocumento $tipo): ?string`, `::formatarExibicao(string $valor, TipoDocumento $tipo): string` e `::formatarIntegracao(string $valor, TipoDocumento $tipo): string`.

- [ ] **Step 1: Escrever testes falhando dos casos REG-CLI-008 a REG-CLI-014 e REG-CLI-029**

Inclua limite em que `fim_em` do anterior é igual a `inicio_em` do novo, sobreposição real, entrada mascarada armazenada pura, saída com/sem máscara, padrão `ISENTO` e distinção corrigir/substituir.

- [ ] **Step 2: Confirmar a falha**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 3: Implementar as regras sem persistir valor padrão**

O serviço deve retornar o padrão apenas em leitura/integração. `corrigir` mantém IDs e período; `substituir` devolve o anterior encerrado e o novo vigente.

- [ ] **Step 4: Executar os testes**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

Expected: todos os cenários de documento passam.

- [ ] **Step 5: Atualizar contexto e commit**

```bash
git add backend/src/Comercial/Cliente/Dominio backend/tests/Cliente/DocumentoClienteTest.php CONTEXTO.md
git commit -m "feat(cliente): implementar documentos e vigencias"
```

### Task 4: Localidades e endereços

**Files:**
- Modify: `backend/Dockerfile`
- Create: `backend/src/Comercial/Cliente/Dominio/Localidade.php`
- Create: `backend/src/Comercial/Cliente/Dominio/NormalizadorLocalidade.php`
- Create: `backend/src/Comercial/Cliente/Dominio/ResultadoCorrespondenciaLocalidade.php`
- Create: `backend/src/Comercial/Cliente/Dominio/EnderecoCliente.php`
- Create: `backend/src/Comercial/Cliente/Dominio/ServicoEnderecosCliente.php`
- Create: `backend/tests/Cliente/EnderecoClienteTest.php`
- Modify: `CONTEXTO.md`

**Interfaces:**
- Produces: `NormalizadorLocalidade::normalizar(string $nome): string`, `ServicoEnderecosCliente::corresponderLocalidade(string $origem, string $codigoExterno, string $nome): ResultadoCorrespondenciaLocalidade`, `::definirPadrao(array $vinculos, string $enderecoId, string $tipoId): array`, `::corrigir(...)` e `::substituir(...)`.

- [ ] **Step 1: Escrever testes falhando dos casos REG-CLI-015 a REG-CLI-020 e do Review Focus Unicode**

Cobrir sem número, CEP genérico, múltiplos tipos, dois vigentes do mesmo tipo, troca de padrão, `São José` versus `SAO  JOSE`, preservação do nome oficial e duas correspondências possíveis retornando `ambiguo`.

- [ ] **Step 2: Confirmar a falha**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 3: Habilitar Unicode normalizado no PHP**

Instalar `libicu-dev`, compilar `intl` no `backend/Dockerfile` e usar `Normalizer`/`Transliterator` para normalização, minúsculas e remoção controlada de diacríticos apenas no valor de comparação.

- [ ] **Step 4: Implementar localidades, equivalência e endereço**

`ResultadoCorrespondenciaLocalidade` admite `encontrado`, `nao_encontrado` e `ambiguo`; correspondência ambígua não escolhe ID.

- [ ] **Step 5: Reconstruir e testar**

Run: `docker compose build backend && docker compose up -d backend && docker compose exec -T backend php tests/executar_cliente.php`

Expected: endereço e Unicode passam; nome oficial continua acentuado.

- [ ] **Step 6: Atualizar contexto e commit**

```bash
git add backend/Dockerfile backend/src/Comercial/Cliente/Dominio backend/tests/Cliente/EnderecoClienteTest.php CONTEXTO.md
git commit -m "feat(cliente): modelar enderecos e localidades"
```

### Task 5: Contatos, finalidades e aplicativos

**Files:**
- Create: `backend/src/Comercial/Cliente/Dominio/ContatoCliente.php`
- Create: `backend/src/Comercial/Cliente/Dominio/TipoContato.php`
- Create: `backend/src/Comercial/Cliente/Dominio/AplicativoComunicacao.php`
- Create: `backend/src/Comercial/Cliente/Dominio/ServicoContatosCliente.php`
- Create: `backend/tests/Cliente/ContatoClienteTest.php`
- Modify: `CONTEXTO.md`

**Interfaces:**
- Produces: `ServicoContatosCliente::destinatarios(array $contatos, string $tipoContatoId, bool $somentePrincipal = false): array`, `::definirPrincipal(...)`, `::corrigir(...)` e `::substituir(...)`.

- [ ] **Step 1: Escrever testes falhando dos casos REG-CLI-021, REG-CLI-022, REG-CLI-029 e REG-CLI-031**

Cobrir um meio por registro, várias finalidades/aplicativos, vários destinatários, um principal por finalidade e catálogos inativos preservando histórico.

- [ ] **Step 2: Confirmar a falha**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 3: Implementar entidades e serviço**

O serviço retorna todos os vigentes quando `somentePrincipal` é falso e exatamente o principal quando verdadeiro; ausência ou duplicidade de principal nesse modo é erro explícito.

- [ ] **Step 4: Executar a regressão**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 5: Atualizar contexto e commit**

```bash
git add backend/src/Comercial/Cliente/Dominio backend/tests/Cliente/ContatoClienteTest.php CONTEXTO.md
git commit -m "feat(cliente): implementar contatos e finalidades"
```

### Task 6: Persistência, autorização e auditoria

**Files:**
- Create: `backend/src/Comercial/Cliente/Dominio/RepositorioClientes.php`
- Create: `backend/src/Comercial/Cliente/Infraestrutura/RepositorioClientesPdo.php`
- Create: `backend/src/Core/Confiabilidade/RegistradorAuditoriaPdo.php`
- Create: `backend/src/Core/Confiabilidade/MetadadosOperacao.php`
- Create: `backend/src/Comercial/Cliente/Aplicacao/ComandoCriarCliente.php`
- Create: `backend/src/Comercial/Cliente/Aplicacao/ServicoClientes.php`
- Create: `backend/tests/Cliente/RepositorioClientesPdoTest.php`
- Create: `backend/tests/Cliente/ServicoClientesTest.php`
- Modify: `CONTEXTO.md`

**Interfaces:**
- Consumes: `ContextoAcesso`, `Autorizador`, PDO e entidades das Tasks 2–5.
- Produces: `RepositorioClientes::salvar(Cliente $cliente): void`, `::obter(string $contratanteId, string $clienteId): Cliente`, `::buscar(FiltroClientes $filtro): array`; `ServicoClientes::criar(ContextoAcesso $contexto, ComandoCriarCliente $comando, MetadadosOperacao $metadados): Cliente` e comandos equivalentes para filhos, correção, substituição, situação e habilitação de unidade.

- [ ] **Step 1: Escrever testes falhando de persistência e isolamento**

Cobrir ciclo completo do agregado, rollback transacional, versão otimista, auditoria antes/depois/origem/correlação/IP/equipamento e tentativas de ler, alterar ou vincular Cliente/unidade de outro contratante.

- [ ] **Step 2: Confirmar a falha**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 3: Implementar repositório PDO e registrador de auditoria**

Toda escrita do agregado e de `auditoria_alteracao` deve usar a mesma transação. Use `versao` no `UPDATE ... WHERE versao = :esperada` e lance `ConflitoVersao` quando nenhuma linha for atualizada.

- [ ] **Step 4: Implementar o serviço de aplicação protegido**

Recursos: `cliente` com operações `consultar`, `criar`, `alterar`, `alterar_situacao`, `manter_catalogo` e `consultar_historico`. Sempre passe contratante e unidade ao `Autorizador`.

- [ ] **Step 5: Executar a regressão**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

Expected: persistência, concorrência, segurança e auditoria passam.

- [ ] **Step 6: Atualizar contexto e commit**

```bash
git add backend/src/Comercial/Cliente backend/src/Core/Confiabilidade/RegistradorAuditoriaPdo.php backend/tests/Cliente CONTEXTO.md
git commit -m "feat(cliente): persistir e autorizar cadastro"
```

### Task 7: API autenticada de Cliente

**Files:**
- Create: `backend/src/Core/Seguranca/ExtratorContextoAcessoHttp.php`
- Create: `backend/src/Comercial/Cliente/Aplicacao/ControladorClientes.php`
- Create: `backend/src/Comercial/Cliente/Aplicacao/RespostaCliente.php`
- Modify: `backend/public/index.php`
- Create: `backend/tests/Cliente/ControladorClientesTest.php`
- Create: `backend/tests/Cliente/RotasClientesTest.php`
- Modify: `contratos/openapi/clientes.yaml`
- Modify: `CONTEXTO.md`

**Interfaces:**
- Consumes: Bearer JWT, `ServicoClientes` e contrato da Task 1.
- Produces: handlers `listar`, `consultar`, `criar`, `alterar`, `adicionarDocumento`, `adicionarEndereco`, `adicionarContato`, `corrigir`, `substituir` e catálogos; cada resposta inclui `X-Correlacao`, `versao` e `situacaoIntegracao`.

- [ ] **Step 1: Escrever testes falhando de controlador e rotas**

Cobrir `401` sem token, `403` fora da unidade, `409` em versão vencida, `422` para dados incompletos, paginação estável e serialização sem vazar outro contratante.

- [ ] **Step 2: Confirmar a falha**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 3: Implementar extração de contexto e controladores**

`ExtratorContextoAcessoHttp::extrair(array $cabecalhos): ContextoAcesso` valida o Bearer com `ServicoTokenJwt`; testes injetam serviço e diretório de identidade controlados.

- [ ] **Step 4: Registrar rotas sem quebrar diagnóstico e tema**

Manter as rotas existentes em `public/index.php`; delegar somente caminhos `/api/clientes` e catálogos ao novo controlador.

- [ ] **Step 5: Executar testes e smoke HTTP**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

Expected: controlador e rotas passam; `GET /api/diagnostico` continua `200`.

- [ ] **Step 6: Atualizar contexto e commit**

```bash
git add backend/src/Core/Seguranca/ExtratorContextoAcessoHttp.php backend/src/Comercial/Cliente/Aplicacao backend/public/index.php backend/tests/Cliente contratos/openapi/clientes.yaml CONTEXTO.md
git commit -m "feat(cliente): expor api autenticada"
```

### Task 8: Pacote Flutter, interface e protocolo offline

**Files:**
- Create: `frontend/packages/clientes/pubspec.yaml`
- Create: `frontend/packages/clientes/lib/clientes.dart`
- Create: `frontend/packages/clientes/lib/src/modelo_cliente.dart`
- Create: `frontend/packages/clientes/lib/src/cliente_api_clientes.dart`
- Create: `frontend/packages/clientes/lib/src/repositorio_clientes.dart`
- Create: `frontend/packages/clientes/lib/src/controlador_clientes.dart`
- Create: `frontend/packages/clientes/test/repositorio_clientes_test.dart`
- Create: `frontend/packages/clientes/test/controlador_clientes_test.dart`
- Create: `frontend/apps/administracao/lib/clientes/pagina_clientes.dart`
- Create: `frontend/apps/administracao/lib/clientes/pagina_edicao_cliente.dart`
- Create: `frontend/apps/administracao/test/pagina_clientes_test.dart`
- Modify: `frontend/apps/administracao/pubspec.yaml`
- Modify: `frontend/apps/administracao/lib/main.dart`
- Modify: `CONTEXTO.md`

**Interfaces:**
- Consumes: contrato OpenAPI, `OperacaoLocal`, `FilaOperacoesOffline`, `BaseLocalSqlite` fornecida pelo core móvel e tema compartilhado.
- Produces: `RepositorioClientes.listar`, `obter`, `salvar`, `corrigir`, `substituir`; `ControladorClientes.carregar`, `salvar` e `sincronizar`; páginas de lista e edição.

- [ ] **Step 1: Confirmar a dependência persistente e criar testes falhando do repositório**

Antes do pacote, executar os testes de `sincronizacao_offline` e confirmar que `BaseLocalSqlite` persiste fila, cursor e registros após reabrir o banco. Depois cobrir JSON da API, criação offline por UUID, operação local com `versaoBase`, reenvio idempotente, estado pendente/conflito e remoção de registro revogado.

- [ ] **Step 2: Confirmar a falha**

Run: `cd frontend/packages/clientes && flutter test`

- [ ] **Step 3: Implementar modelos, cliente HTTP, repositório e controlador**

O repositório depende da abstração `BaseLocal`; `BaseLocalSqlite` é injetada em produção e `BaseLocalEmMemoria` fica restrita aos testes unitários.

- [ ] **Step 4: Escrever testes de widget falhando**

Cobrir busca, filtros, valor herdado versus exceção, abas de documentos/endereços/contatos, estado de sincronização e mensagens de validação.

- [ ] **Step 5: Implementar as páginas usando `componentes_visuais`**

Não codificar cores, raios ou espaçamentos locais; obter tudo de `Theme.of(context)` e do pacote compartilhado.

- [ ] **Step 6: Executar testes e análise**

Run: `cd frontend/packages/clientes && flutter test && flutter analyze`

Run: `cd ../../apps/administracao && flutter test && flutter analyze`

Expected: todos passam sem warnings.

- [ ] **Step 7: Atualizar contexto e commit**

```bash
git add frontend/packages/clientes frontend/apps/administracao CONTEXTO.md
git commit -m "feat(cliente): criar interface flutter e suporte offline"
```

### Task 9: Validação integrada do Bloco A

**Files:**
- Create: `scripts/validar-cliente-bloco-a.ps1`
- Modify: `docs/validacoes/fase-8.md`
- Modify: `docs/migracao/rotinas/LEG-001-cliente.md`
- Modify: `CONTEXTO.md`

**Interfaces:**
- Consumes: entregas das Tasks 1–8.
- Produces: um comando único de validação técnica e evidência atualizada do Bloco A.

- [ ] **Step 1: Escrever o script de validação com falha rápida**

O script aplica migrações, executa testes PHP, testes/análise do pacote Flutter e app, valida `/api/diagnostico` e executa smoke autenticado de listar/criar/consultar Cliente.

- [ ] **Step 2: Executar a validação completa**

Run: `.\scripts\validar-cliente-bloco-a.ps1`

Expected: exit code `0`, sem falhas PHP/Dart e smoke HTTP aprovado.

- [ ] **Step 3: Atualizar checklist e regressão**

Marcar somente os casos realmente automatizados; manter validação humana visual como pendente. Registrar comandos e resultados em `docs/validacoes/fase-8.md` e `CONTEXTO.md`.

- [ ] **Step 4: Commit**

```bash
git add scripts/validar-cliente-bloco-a.ps1 docs/validacoes/fase-8.md docs/migracao/rotinas/LEG-001-cliente.md CONTEXTO.md
git commit -m "test(cliente): validar bloco a de cadastro"
```
