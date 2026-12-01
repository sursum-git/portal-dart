# Cliente — Bloco C: Receita Federal Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Consultar dados da Receita Federal, apresentar proposta comparativa, aplicar somente itens confirmados, preservar sócios/CNAEs com histórico e sincronizar a confirmação ao ERP.

**Architecture:** A consulta usa uma porta `ProvedorReceitaFederal`, executada assincronamente e independente do fornecedor escolhido. A resposta original e propostas normalizadas são persistidas sem alterar o Cliente. Um serviço transacional de confirmação aplica somente as escolhas do usuário, registra auditoria/histórico e usa a outbox do Bloco B para enviar o resultado ao ERP.

**Tech Stack:** PHP 8.4, PostgreSQL 17, PDO, processamento assíncrono/outbox do core, OpenAPI 3.1, Flutter 3.50, Dart 3.14 e Blocos A/B de Cliente.

**Spec:** `docs/superpowers/specs/2026-11-30-cliente-design.md`

## Global Constraints

- Blocos A e B devem estar aprovados tecnicamente antes desta execução.
- Resposta da Receita nunca altera o cadastro oficial antes da confirmação humana.
- A resposta original, fornecedor, horário, CNPJ e correlação são preservados.
- Confirmação parcial aplica somente itens escolhidos e gera integração normal com o ERP.
- Sócios e CNAEs mantêm início/fim de vigência e consulta de origem.
- O fornecedor real não é escolhido neste plano; o domínio depende de uma porta substituível.
- Cada tarefa começa pelo teste falhando, termina com testes passando e atualiza `CONTEXTO.md`.

## Review Focus

- Timeout, resposta parcial ou carga malformada do fornecedor não pode alterar Cliente e será testado na Task 2.
- Apenas consultar ou comparar não pode produzir alteração oficial nem outbox e será testado na Task 3.
- Confirmação parcial deve aplicar exatamente os itens selecionados, com antes/depois, na Task 4.
- Nova consulta só encerra sócios/CNAEs cuja remoção o usuário confirmar, sem apagar histórico; isso será testado na Task 4.
- Repetir a confirmação com a mesma idempotência não pode aplicar duas vezes nem duplicar evento ERP, na Task 4.

---

## Estrutura de arquivos

- `backend/migrations/011_criar_receita_federal_cliente.sql`: consultas, propostas, sócios e CNAEs.
- `backend/src/Comercial/Cliente/ReceitaFederal/`: provedor, normalização, comparação, confirmação e worker.
- `contratos/openapi/receita-federal-clientes.yaml`: consulta, acompanhamento e confirmação.
- `frontend/packages/clientes/`: modelos/controladores da consulta.
- `frontend/apps/administracao/lib/clientes/`: tela comparativa e confirmação.

### Task 1: Esquema e contrato da Receita Federal

**Files:**
- Create: `backend/migrations/011_criar_receita_federal_cliente.sql`
- Create: `backend/tests/Cliente/MigracaoReceitaFederalClienteTest.php`
- Create: `backend/tests/Cliente/ContratoReceitaFederalClienteTest.php`
- Create: `contratos/openapi/receita-federal-clientes.yaml`
- Modify: `CONTEXTO.md`

**Interfaces:**
- Consumes: `cliente`, `cliente_documento`, `evento_outbox` e `processamento_assincrono`.
- Produces: `consulta_receita_federal`, `proposta_dado_receita`, `proposta_socio_receita`, `proposta_cnae_receita`, `cliente_socio`, `cnae` e `cliente_cnae`.

- [ ] **Step 1: Escrever testes falhando do esquema**

Verificar isolamento por contratante, resposta original JSONB, estados `pendente/processando/concluida/falhou`, decisão de proposta `pendente/aplicar/ignorar`, vigência de sócio/CNAE e um único CNAE principal vigente por Cliente.

- [ ] **Step 2: Confirmar a falha**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 3: Criar migração aditiva e índices**

Indexar consultas por Cliente/data, propostas pendentes e vínculos vigentes; todas as FKs comerciais incluem `contratante_id`.

- [ ] **Step 4: Escrever contrato OpenAPI e teste**

Rotas: `POST /api/clientes/{id}/consultas-receita-federal`, `GET /api/consultas-receita-federal/{id}` e `POST /api/consultas-receita-federal/{id}/confirmacao`; exigir idempotência, correlação e versões.

- [ ] **Step 5: Aplicar e testar**

Run: `docker compose exec -T backend php bin/migrar.php && docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 6: Atualizar contexto e commit**

```bash
git add backend/migrations/011_criar_receita_federal_cliente.sql backend/tests/Cliente contratos/openapi/receita-federal-clientes.yaml CONTEXTO.md
git commit -m "feat(cliente): criar esquema de consulta receita"
```

### Task 2: Porta do provedor e consulta assíncrona

**Files:**
- Create: `backend/src/Comercial/Cliente/ReceitaFederal/ProvedorReceitaFederal.php`
- Create: `backend/src/Comercial/Cliente/ReceitaFederal/RespostaReceitaFederal.php`
- Create: `backend/src/Comercial/Cliente/ReceitaFederal/ConsultaReceitaFederal.php`
- Create: `backend/src/Comercial/Cliente/ReceitaFederal/RepositorioConsultasReceitaFederal.php`
- Create: `backend/src/Comercial/Cliente/ReceitaFederal/RepositorioConsultasReceitaFederalPdo.php`
- Create: `backend/src/Comercial/Cliente/ReceitaFederal/ServicoConsultaReceitaFederal.php`
- Create: `backend/bin/processar-consultas-receita.php`
- Create: `backend/tests/Cliente/ConsultaReceitaFederalTest.php`
- Modify: `CONTEXTO.md`

**Interfaces:**
- Produces: `ProvedorReceitaFederal::consultar(string $cnpj, string $correlacao): RespostaReceitaFederal`; `ServicoConsultaReceitaFederal::solicitar(ContextoAcesso $contexto, string $clienteId, string $cnpj, string $idempotencia, string $correlacao): ConsultaReceitaFederal`; `::processar(int $limite): ResultadoLoteConsultas`.

- [ ] **Step 1: Escrever testes falhando de solicitação**

Cobrir permissão `consultar_receita`, CNPJ do Cliente, idempotência, consulta pendente e isolamento de contratante.

- [ ] **Step 2: Escrever testes falhando do provedor**

Usar provedor falso para sucesso, timeout, carga parcial e carga malformada; falhas preservam estado/erro seguro, não alteram Cliente e permitem retentativa controlada.

- [ ] **Step 3: Confirmar as falhas**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 4: Implementar porta, repositório e serviço**

Guardar a resposta original antes de normalizar. O worker usa `FOR UPDATE SKIP LOCKED`, limite explícito e tentativas do processamento assíncrono.

- [ ] **Step 5: Executar testes**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 6: Atualizar contexto e commit**

```bash
git add backend/src/Comercial/Cliente/ReceitaFederal backend/bin/processar-consultas-receita.php backend/tests/Cliente/ConsultaReceitaFederalTest.php CONTEXTO.md
git commit -m "feat(cliente): consultar receita de forma assincrona"
```

### Task 3: Normalização e proposta comparativa

**Files:**
- Create: `backend/src/Comercial/Cliente/ReceitaFederal/PropostaDadoReceita.php`
- Create: `backend/src/Comercial/Cliente/ReceitaFederal/PropostaSocioReceita.php`
- Create: `backend/src/Comercial/Cliente/ReceitaFederal/PropostaCnaeReceita.php`
- Create: `backend/src/Comercial/Cliente/ReceitaFederal/ComparadorDadosReceita.php`
- Create: `backend/src/Comercial/Cliente/ReceitaFederal/NormalizadorRespostaReceita.php`
- Create: `backend/tests/Cliente/ComparadorDadosReceitaTest.php`
- Modify: `CONTEXTO.md`

**Interfaces:**
- Produces: `NormalizadorRespostaReceita::normalizar(RespostaReceitaFederal $resposta): DadosReceitaNormalizados`; `ComparadorDadosReceita::comparar(Cliente $cliente, DadosReceitaNormalizados $recebidos): ConjuntoPropostasReceita`.

- [ ] **Step 1: Escrever testes falhando da normalização**

Cobrir CNPJ com/sem máscara, nomes oficiais, endereço com CEP genérico, CNAE principal/secundário, sócios repetidos e campos ausentes.

- [ ] **Step 2: Escrever testes falhando da comparação sem efeito colateral**

Classificar propostas como `igual`, `novo`, `diferente` ou `sem_correspondencia`; apenas executar comparação não altera tabelas oficiais, auditoria ou outbox.

- [ ] **Step 3: Confirmar as falhas**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 4: Implementar normalizador e comparador**

Reutilizar `NormalizadorLocalidade`; equivalência ambígua gera proposta pendente de escolha, nunca criação/fusão automática da localidade.

- [ ] **Step 5: Executar regressão**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 6: Atualizar contexto e commit**

```bash
git add backend/src/Comercial/Cliente/ReceitaFederal backend/tests/Cliente/ComparadorDadosReceitaTest.php CONTEXTO.md
git commit -m "feat(cliente): comparar dados recebidos da receita"
```

### Task 4: Confirmação seletiva, histórico e ERP

**Files:**
- Create: `backend/src/Comercial/Cliente/ReceitaFederal/ItemConfirmacaoReceita.php`
- Create: `backend/src/Comercial/Cliente/ReceitaFederal/ComandoConfirmarDadosReceita.php`
- Create: `backend/src/Comercial/Cliente/ReceitaFederal/ServicoConfirmacaoReceita.php`
- Create: `backend/tests/Cliente/ConfirmacaoReceitaFederalTest.php`
- Modify: `backend/src/Comercial/Cliente/Aplicacao/ServicoClientes.php`
- Modify: `CONTEXTO.md`

**Interfaces:**
- Consumes: propostas pendentes, `ServicoClientes`, auditoria e outbox do Bloco B.
- Produces: `ServicoConfirmacaoReceita::confirmar(ContextoAcesso $contexto, ComandoConfirmarDadosReceita $comando, string $idempotencia, string $correlacao): ResultadoConfirmacaoReceita`.

- [ ] **Step 1: Escrever testes falhando da confirmação parcial**

Selecionar razão social e um CNAE, ignorar endereço e sócio; somente selecionados mudam. Verificar antes/depois, usuário, fonte, consulta e correlação.

- [ ] **Step 2: Escrever testes falhando de histórico**

Nova confirmação encerra somente a vigência de sócio/CNAE cuja proposta de remoção foi selecionada pelo usuário, preserva o registro antigo, abre o novo conjunto confirmado e mantém no máximo um CNAE principal vigente.

- [ ] **Step 3: Escrever teste falhando de idempotência e outbox**

Repetir a mesma confirmação retorna o primeiro resultado e mantém um único evento ERP; mesma chave com seleção diferente é rejeitada.

- [ ] **Step 4: Confirmar as falhas**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 5: Implementar confirmação transacional**

Validar versão do Cliente e estado da consulta. Aplicar dados, históricos, decisões, auditoria e outbox numa transação; qualquer falha reverte tudo.

- [ ] **Step 6: Executar regressão**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 7: Atualizar contexto e commit**

```bash
git add backend/src/Comercial/Cliente backend/tests/Cliente/ConfirmacaoReceitaFederalTest.php CONTEXTO.md
git commit -m "feat(cliente): confirmar dados da receita com historico"
```

### Task 5: API de consulta e confirmação

**Files:**
- Create: `backend/src/Comercial/Cliente/Aplicacao/ControladorReceitaFederalCliente.php`
- Create: `backend/tests/Cliente/ControladorReceitaFederalClienteTest.php`
- Modify: `backend/public/index.php`
- Modify: `contratos/openapi/receita-federal-clientes.yaml`
- Modify: `CONTEXTO.md`

**Interfaces:**
- Consumes: serviços das Tasks 2–4.
- Produces: handlers `solicitar`, `consultar` e `confirmar`, com resposta contendo consulta, propostas, situação, correlação e versão do Cliente.

- [ ] **Step 1: Escrever testes falhando do controlador**

Cobrir permissões separadas `consultar_receita`/`confirmar_receita`, idempotência, consulta ainda processando, proposta ambígua, versão vencida e Cliente de outro contratante.

- [ ] **Step 2: Confirmar a falha**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 3: Implementar controlador e rotas**

Use `202` para consulta pendente, `200` para concluída/confirmada, `409` para versão ou idempotência conflitante e `422` para seleção inválida.

- [ ] **Step 4: Executar testes**

Run: `docker compose exec -T backend php tests/executar_cliente.php`

- [ ] **Step 5: Atualizar contexto e commit**

```bash
git add backend/src/Comercial/Cliente/Aplicacao/ControladorReceitaFederalCliente.php backend/public/index.php backend/tests/Cliente/ControladorReceitaFederalClienteTest.php contratos/openapi/receita-federal-clientes.yaml CONTEXTO.md
git commit -m "feat(cliente): expor consulta e confirmacao da receita"
```

### Task 6: Comparação e confirmação no Flutter

**Files:**
- Create: `frontend/packages/clientes/lib/src/modelo_consulta_receita.dart`
- Create: `frontend/packages/clientes/lib/src/repositorio_receita_federal.dart`
- Create: `frontend/packages/clientes/lib/src/controlador_receita_federal.dart`
- Create: `frontend/packages/clientes/test/controlador_receita_federal_test.dart`
- Create: `frontend/apps/administracao/lib/clientes/pagina_receita_federal_cliente.dart`
- Create: `frontend/apps/administracao/test/pagina_receita_federal_cliente_test.dart`
- Modify: `frontend/apps/administracao/lib/clientes/pagina_edicao_cliente.dart`
- Modify: `CONTEXTO.md`

**Interfaces:**
- Consumes: API da Task 5.
- Produces: estados `ociosa`, `consultando`, `pronta`, `confirmando`, `confirmada` e `falhou`; seleção individual de campos, sócios e CNAEs.

- [ ] **Step 1: Escrever testes falhando do controlador**

Cobrir polling controlado, timeout visível, seleção parcial, confirmação única, repetição segura e atualização do Cliente após sucesso.

- [ ] **Step 2: Escrever testes falhando de widget**

Exigir comparação atual/Receita, origem e horário, seções separadas para sócios/CNAEs, checkbox por item e confirmação explícita. Nada deve aparecer pré-confirmado sem ação do usuário.

- [ ] **Step 3: Confirmar as falhas**

Run: `cd frontend/packages/clientes && flutter test`

Run: `cd ../../apps/administracao && flutter test`

- [ ] **Step 4: Implementar controlador e página**

Usar o tema compartilhado; exibir correlação em erros técnicos e manter a seleção do usuário durante atualização de estado.

- [ ] **Step 5: Executar testes e análise**

Run: `cd frontend/packages/clientes && flutter test && flutter analyze`

Run: `cd ../../apps/administracao && flutter test && flutter analyze`

- [ ] **Step 6: Atualizar contexto e commit**

```bash
git add frontend/packages/clientes frontend/apps/administracao CONTEXTO.md
git commit -m "feat(cliente): revisar dados da receita no flutter"
```

### Task 7: Validação integrada e encerramento do desenho de Cliente

**Files:**
- Create: `scripts/validar-cliente-bloco-c.ps1`
- Create: `backend/tests/Cliente/FluxoReceitaFederalTest.php`
- Modify: `docs/validacoes/fase-8.md`
- Modify: `docs/migracao/rotinas/LEG-001-cliente.md`
- Modify: `CONTEXTO.md`

**Interfaces:**
- Consumes: Blocos A, B e C completos.
- Produces: validação técnica única do fluxo Cliente e evidência para validação humana.

- [ ] **Step 1: Criar cenário ponta a ponta com provedor falso**

Criar Cliente, consultar Receita, comparar, confirmar somente parte, verificar histórico, auditoria e um evento ERP; repetir consulta/confirmação e comprovar idempotência.

- [ ] **Step 2: Criar o script de validação**

Aplicar migrações, rodar toda a suíte PHP, contratos, testes/análise Flutter e smoke HTTP das três capacidades.

- [ ] **Step 3: Executar validação completa**

Run: `.\scripts\validar-cliente-bloco-c.ps1`

Expected: exit code `0`; REG-CLI-001 a REG-CLI-032 automatizados conforme responsabilidade técnica, sem alterar dados não confirmados.

- [ ] **Step 4: Atualizar checklist e contexto**

Marcar implementação técnica dos blocos A/B/C, registrar evidências e manter explicitamente pendentes as validações visual, funcional conjunta e integrações com ERP/Receita reais.

- [ ] **Step 5: Commit**

```bash
git add scripts/validar-cliente-bloco-c.ps1 backend/tests/Cliente/FluxoReceitaFederalTest.php docs/validacoes/fase-8.md docs/migracao/rotinas/LEG-001-cliente.md CONTEXTO.md
git commit -m "test(cliente): validar fluxo completo de cliente"
```
