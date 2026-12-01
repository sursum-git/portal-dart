# Cliente — Bloco B: Integração ERP e Conflitos Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Sincronizar Cliente bidirecionalmente com o ERP, com identificação segura, idempotência, combinação por campo, conflitos explícitos, retentativas e operação gradual.

**Architecture:** Mensagens do ERP entram por um adaptador e passam por identificação e idempotência antes de alcançar o domínio. Alterações do portal gravam o agregado e `evento_outbox` na mesma transação; um worker usa uma porta de ERP substituível. Versões por campo permitem combinar mudanças independentes e registrar conflito quando os dois lados alteraram o mesmo campo desde o último ponto comum.

**Tech Stack:** PHP 8.4, PostgreSQL 17, PDO, outbox existente, OpenAPI 3.1, Flutter 3.50, Dart 3.14 e pacote `clientes` entregue pelo Bloco A.

**Spec:** `docs/superpowers/specs/2026-11-30-cliente-design.md`

## Global Constraints

- O Bloco A deve estar aprovado tecnicamente antes desta execução.
- Nenhuma mensagem ambígua pode criar vínculo ou mesclar Cliente automaticamente.
- Mesma chave idempotente e mesma carga reutilizam o resultado; mesma chave com outra carga é erro.
- Campos diferentes podem ser combinados; o mesmo campo divergente gera conflito sem sobrescrita.
- Falha de ERP não desfaz gravação válida no portal.
- Toda integração preserva contratante, unidade, origem, versão e correlação.
- Cada tarefa começa pelo teste falhando, termina com testes passando e atualiza `CONTEXTO.md`.

## Review Focus

- Reutilização de chave idempotente com carga diferente deve ser rejeitada e será testada na Task 3.
- CNPJ ou código que encontra mais de um Cliente deve produzir vínculo manual, nunca mesclagem, na Task 2.
- Alterações concorrentes em campos diferentes e no mesmo campo precisam de resultados opostos e serão testadas na Task 3.
- Timeout após o ERP ter recebido uma mensagem não pode duplicar o efeito na retentativa e será testado na Task 4.
- Mensagem de outro contratante/unidade deve ser rejeitada; Cliente bloqueado pode receber atualização cadastral, mas continua impedido de uso comercial. Ambos serão testados na Task 3.

---

## Estrutura de arquivos

- `backend/migrations/010_criar_integracao_cliente.sql`: identidade externa, inbox, versões de campo, conflitos, tentativas e modo de integração.
- `backend/src/Comercial/Cliente/Integracao/`: entrada, identificação, combinação, saída e worker.
- `contratos/openapi/integracao-clientes.yaml`: entrada técnica, acompanhamento e resolução de conflito.
- `frontend/packages/clientes/`: modelos/estado de sincronização e conflito.
- `frontend/apps/administracao/lib/clientes/`: páginas de pendências e resolução.

### Task 1: Esquema e contrato da integração

**Files:**
- Create: `backend/migrations/010_criar_integracao_cliente.sql`
- Create: `backend/tests/Cliente/MigracaoIntegracaoClienteTest.php`
- Create: `backend/tests/Cliente/ContratoIntegracaoClienteTest.php`
- Create: `contratos/openapi/integracao-clientes.yaml`
- Modify: `CONTEXTO.md`

**Interfaces:**
- Consumes: `cliente`, `cliente_unidade` e `evento_outbox`.
- Produces: `identificador_integracao_cliente`, `mensagem_integracao_cliente`, `versao_campo_cliente`, `conflito_sincronizacao_cliente`, `tentativa_integracao_cliente` e `configuracao_integracao_cliente`.

- [ ] **Step 1: Escrever testes falhando da migração**

Verificar FKs compostas por contratante, unicidade `(contratante_id, sistema, unidade_id, codigo_externo)`, unicidade da chave idempotente por sistema/contratante, estados permitidos do conflito e modos `observacao`/`envio`.

- [ ] **Step 2: Confirmar a falha**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 3: Criar a migração aditiva**

`versao_campo_cliente` deve identificar agregado, registro filho opcional, campo, versão do portal, versão do ERP e valor do último ponto comum. `mensagem_integracao_cliente` preserva hash da carga e resultado JSON.

- [ ] **Step 4: Escrever OpenAPI e teste do contrato**

Rotas: `POST /api/integracoes/erp/clientes`, `GET /api/clientes/{id}/integracoes`, `GET /api/conflitos-sincronizacao-clientes` e `POST /api/conflitos-sincronizacao-clientes/{id}/resolucao`; exigir correlação e idempotência.

- [ ] **Step 5: Aplicar e testar**

Run: `docker compose exec -T backend php bin/migrar.php && docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 6: Atualizar contexto e commit**

```bash
git add backend/migrations/010_criar_integracao_cliente.sql backend/tests/Cliente contratos/openapi/integracao-clientes.yaml CONTEXTO.md
git commit -m "feat(cliente): criar esquema de integracao erp"
```

### Task 2: Identificação segura de Cliente

**Files:**
- Create: `backend/src/Comercial/Cliente/Integracao/EntradaClienteErp.php`
- Create: `backend/src/Comercial/Cliente/Integracao/ResultadoIdentificacaoCliente.php`
- Create: `backend/src/Comercial/Cliente/Integracao/RepositorioIdentificadoresCliente.php`
- Create: `backend/src/Comercial/Cliente/Integracao/RepositorioIdentificadoresClientePdo.php`
- Create: `backend/src/Comercial/Cliente/Integracao/ServicoIdentificacaoCliente.php`
- Create: `backend/tests/Cliente/IdentificacaoClienteTest.php`
- Modify: `CONTEXTO.md`

**Interfaces:**
- Produces: `ServicoIdentificacaoCliente::identificar(EntradaClienteErp $entrada): ResultadoIdentificacaoCliente`; resultados `identificado`, `novo` ou `ambiguo`, com candidatos somente no último caso.

- [ ] **Step 1: Escrever testes falhando da ordem de identificação**

Exercitar: vínculo externo; correlação de criação do portal; código ERP+unidade; CNPJ vigente único; nenhum resultado; dois resultados por CNPJ; código de unidade diferente não confundindo o Cliente.

- [ ] **Step 2: Confirmar a falha**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 3: Implementar a ordem sem heurística adicional**

Parar na primeira etapa inequívoca. Qualquer etapa com múltiplos candidatos retorna `ambiguo`; nunca usar nome ou razão social como chave automática.

- [ ] **Step 4: Executar testes**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 5: Atualizar contexto e commit**

```bash
git add backend/src/Comercial/Cliente/Integracao backend/tests/Cliente/IdentificacaoClienteTest.php CONTEXTO.md
git commit -m "feat(cliente): identificar registros recebidos do erp"
```

### Task 3: Inbox idempotente, combinação e conflito por campo

**Files:**
- Create: `backend/src/Comercial/Cliente/Integracao/MudancaCampoCliente.php`
- Create: `backend/src/Comercial/Cliente/Integracao/ConflitoSincronizacaoCliente.php`
- Create: `backend/src/Comercial/Cliente/Integracao/RepositorioIntegracaoCliente.php`
- Create: `backend/src/Comercial/Cliente/Integracao/RepositorioIntegracaoClientePdo.php`
- Create: `backend/src/Comercial/Cliente/Integracao/ServicoRecepcaoClienteErp.php`
- Create: `backend/tests/Cliente/RecepcaoClienteErpTest.php`
- Modify: `backend/src/Comercial/Cliente/Aplicacao/ServicoClientes.php`
- Modify: `CONTEXTO.md`

**Interfaces:**
- Consumes: `EntradaClienteErp`, `ServicoIdentificacaoCliente`, `RepositorioClientes` e versões de campo.
- Produces: `ServicoRecepcaoClienteErp::receber(EntradaClienteErp $entrada, string $chaveIdempotencia, string $correlacao): ResultadoRecepcaoCliente`; situações `aplicado`, `repetido`, `conflito`, `vinculo_manual` ou `rejeitado`.

- [ ] **Step 1: Escrever testes falhando da inbox**

Cobrir repetição idêntica, chave repetida com carga diferente, isolamento de contratante/unidade, criação incompleta, persistência do resultado anterior e atualização cadastral de Cliente bloqueado sem reativá-lo nem liberá-lo para uso comercial.

- [ ] **Step 2: Escrever testes falhando de combinação**

Cobrir portal altera `nome_abreviado` e ERP altera `razao_social` (combina); ambos alteram `razao_social` (conflito); filhos diferentes (combina); mesmo filho/campo (conflito).

- [ ] **Step 3: Confirmar as falhas**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 4: Implementar transação de recepção**

Gravar inbox, alteração/auditoria, versões de campo e conflitos na mesma transação. Não avançar o ponto comum de campo em conflito.

- [ ] **Step 5: Executar regressão**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

Expected: idempotência, combinação e conflito passam.

- [ ] **Step 6: Atualizar contexto e commit**

```bash
git add backend/src/Comercial/Cliente backend/tests/Cliente/RecepcaoClienteErpTest.php CONTEXTO.md
git commit -m "feat(cliente): receber alteracoes do erp com conflitos"
```

### Task 4: Outbox, adaptador ERP e retentativas

**Files:**
- Create: `backend/src/Comercial/Cliente/Integracao/EventoClienteIntegracao.php`
- Create: `backend/src/Comercial/Cliente/Integracao/AdaptadorErpCliente.php`
- Create: `backend/src/Comercial/Cliente/Integracao/ResultadoEnvioClienteErp.php`
- Create: `backend/src/Comercial/Cliente/Integracao/PublicadorClienteErp.php`
- Create: `backend/src/Comercial/Cliente/Integracao/AdaptadorErpClienteHttp.php`
- Create: `backend/bin/processar-integracao-clientes.php`
- Create: `backend/tests/Cliente/PublicadorClienteErpTest.php`
- Modify: `backend/src/Comercial/Cliente/Aplicacao/ServicoClientes.php`
- Modify: `CONTEXTO.md`

**Interfaces:**
- Produces: `AdaptadorErpCliente::enviar(EventoClienteIntegracao $evento): ResultadoEnvioClienteErp`; `PublicadorClienteErp::processar(int $limite): ResultadoLoteIntegracao`.

- [ ] **Step 1: Escrever testes falhando da outbox atômica**

Confirmar que criar/alterar Cliente grava um único evento com agregado, campos alterados, unidade e correlação; rollback da alteração não deixa evento órfão.

- [ ] **Step 2: Escrever testes falhando de retentativa**

Simular timeout depois do aceite do ERP, resposta transitória, erro definitivo e reprocessamento. A mesma `idempotencia` deve acompanhar todas as tentativas e impedir efeito duplicado.

- [ ] **Step 3: Confirmar as falhas**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 4: Implementar publicador e porta do ERP**

Eventos: `cliente.criado`, `cliente.alterado`, `cliente.situacao_alterada` e `cliente.unidade_habilitada`. Marcar `publicado_em` somente após confirmação do adaptador.

- [ ] **Step 5: Implementar worker de lote**

`php bin/processar-integracao-clientes.php --limite=100` processa pendentes com bloqueio `FOR UPDATE SKIP LOCKED`, registra tentativa e retorna código diferente de zero somente em falha de infraestrutura do worker.

- [ ] **Step 6: Executar testes**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 7: Atualizar contexto e commit**

```bash
git add backend/src/Comercial/Cliente backend/bin/processar-integracao-clientes.php backend/tests/Cliente/PublicadorClienteErpTest.php CONTEXTO.md
git commit -m "feat(cliente): publicar alteracoes para o erp"
```

### Task 5: Resolução de conflitos e API de integração

**Files:**
- Create: `backend/src/Comercial/Cliente/Integracao/ComandoResolverConflito.php`
- Create: `backend/src/Comercial/Cliente/Integracao/ServicoConflitosCliente.php`
- Create: `backend/src/Comercial/Cliente/Aplicacao/ControladorIntegracaoClientes.php`
- Create: `backend/tests/Cliente/ConflitosClienteTest.php`
- Create: `backend/tests/Cliente/ControladorIntegracaoClientesTest.php`
- Modify: `backend/public/index.php`
- Modify: `contratos/openapi/integracao-clientes.yaml`
- Modify: `CONTEXTO.md`

**Interfaces:**
- Produces: `ServicoConflitosCliente::listar(ContextoAcesso $contexto, FiltroConflitos $filtro): array`; `::resolver(ContextoAcesso $contexto, ComandoResolverConflito $comando, string $correlacao): ConflitoSincronizacaoCliente` com escolhas `portal`, `erp` ou `informado`.

- [ ] **Step 1: Escrever testes falhando de resolução**

Cobrir as três escolhas, permissão `resolver_conflito`, conflito já resolvido, versão alterada depois da abertura e evento de saída após resolução.

- [ ] **Step 2: Escrever testes falhando das rotas**

Cobrir entrada ERP autenticada por identidade técnica, listagem restrita por contratante/unidade e respostas `200`, `202`, `403`, `409` e `422`.

- [ ] **Step 3: Confirmar as falhas**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 4: Implementar serviço, controlador e rotas**

Resolução grava decisão, auditoria, nova versão de campo, atualização do agregado e outbox na mesma transação.

- [ ] **Step 5: Executar testes**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 6: Atualizar contexto e commit**

```bash
git add backend/src/Comercial/Cliente backend/public/index.php backend/tests/Cliente contratos/openapi/integracao-clientes.yaml CONTEXTO.md
git commit -m "feat(cliente): resolver conflitos de sincronizacao"
```

### Task 6: Estado e resolução no Flutter

**Files:**
- Create: `frontend/packages/clientes/lib/src/modelo_integracao_cliente.dart`
- Create: `frontend/packages/clientes/lib/src/repositorio_conflitos_cliente.dart`
- Create: `frontend/packages/clientes/lib/src/controlador_conflitos_cliente.dart`
- Create: `frontend/packages/clientes/test/controlador_conflitos_cliente_test.dart`
- Create: `frontend/apps/administracao/lib/clientes/pagina_integracoes_cliente.dart`
- Create: `frontend/apps/administracao/lib/clientes/pagina_conflitos_cliente.dart`
- Create: `frontend/apps/administracao/test/pagina_conflitos_cliente_test.dart`
- Modify: `frontend/apps/administracao/lib/clientes/pagina_edicao_cliente.dart`
- Modify: `CONTEXTO.md`

**Interfaces:**
- Consumes: API da Task 5.
- Produces: lista de tentativas/conflitos, comparação base/portal/ERP e ações `usarPortal`, `usarErp`, `usarValorInformado`.

- [ ] **Step 1: Escrever testes falhando de estado**

Cobrir `sincronizado`, `pendente`, `com_erro`, `em_conflito`, atualização após resolução e proibição de resolver sem permissão.

- [ ] **Step 2: Escrever testes falhando de widget**

Verificar comparação lado a lado, origem/horário, seleção das três estratégias e confirmação explícita.

- [ ] **Step 3: Confirmar as falhas**

Run: `cd frontend/packages/clientes && flutter test`

Run: `cd ../../apps/administracao && flutter test`

- [ ] **Step 4: Implementar modelos, controlador e páginas**

Valores sensíveis são exibidos somente a usuários com permissão; erros técnicos mostram correlação e mensagem segura.

- [ ] **Step 5: Executar testes e análise**

Run: `cd frontend/packages/clientes && flutter test && flutter analyze`

Run: `cd ../../apps/administracao && flutter test && flutter analyze`

- [ ] **Step 6: Atualizar contexto e commit**

```bash
git add frontend/packages/clientes frontend/apps/administracao CONTEXTO.md
git commit -m "feat(cliente): exibir integracoes e conflitos"
```

### Task 7: Modo de observação e validação do Bloco B

**Files:**
- Create: `scripts/validar-cliente-bloco-b.ps1`
- Create: `backend/tests/Cliente/ConvivenciaErpTest.php`
- Modify: `docs/validacoes/fase-8.md`
- Modify: `docs/migracao/rotinas/LEG-001-cliente.md`
- Modify: `CONTEXTO.md`

**Interfaces:**
- Consumes: entregas das Tasks 1–6.
- Produces: validação repetível e chave de modo `observacao`/`envio` por contratante.

- [ ] **Step 1: Escrever teste falhando do modo observação**

No modo `observacao`, produzir a carga e registrar comparação/tentativa, mas não chamar `AdaptadorErpCliente`; no modo `envio`, chamar uma vez com a mesma carga aprovada.

- [ ] **Step 2: Implementar a chave de convivência**

Consultar `configuracao_integracao_cliente` no publicador e expor alteração somente a permissão administrativa específica.

- [ ] **Step 3: Criar o script de validação**

Executar migrações, PHP, Flutter e cenário simulado portal→ERP→portal, incluindo repetição, combinação e conflito.

- [ ] **Step 4: Executar validação completa**

Run: `.\scripts\validar-cliente-bloco-b.ps1`

Expected: exit code `0`; modo observação sem envio; modo envio idempotente; conflitos registrados.

- [ ] **Step 5: Atualizar checklist e commit**

```bash
git add scripts/validar-cliente-bloco-b.ps1 backend/tests/Cliente/ConvivenciaErpTest.php docs/validacoes/fase-8.md docs/migracao/rotinas/LEG-001-cliente.md CONTEXTO.md
git commit -m "test(cliente): validar bloco b de integracao erp"
```
