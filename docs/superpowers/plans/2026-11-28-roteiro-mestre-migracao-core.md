# Roteiro mestre da migração do core

> **Para execução assistida:** cada fase deve possuir um plano de implementação próprio, com passos em checklist. As Fases 0 a 7 avançam mediante testes técnicos; o aceite funcional humano será único, após todas elas estarem prontas.

**Objetivo:** Migrar o portal comercial existente para a nova arquitetura, preservando regras já validadas e construindo um core reutilizável antes da migração dos domínios de negócio.

**Estratégia:** Migração incremental por capacidades do core e, depois, por domínio comercial. Cada fase produz software utilizável, testes automatizados, evidências e um checklist de validação humana. O portal atual permanece como referência comportamental durante a transição.

**Referências:**

- `01_especificacao_core.md`
- `02_requisitos_funcionais.md`
- `docs/plano-diretor-core-e-regras-de-negocio.md`

## Regras permanentes

- Classes, módulos, tabelas, campos, serviços e eventos próprios usam nomenclatura em português; bibliotecas e protocolos externos preservam seus nomes.
- O sistema inicia como monólito modular: não criar microsserviços ou Kubernetes sem ADR aprovado.
- PostgreSQL é a fonte permanente; Valkey é apoio de cache, coordenação ou transporte, nunca a única fonte de dados de negócio.
- Backend valida segurança, regras e isolamento independentemente da interface.
- Operações, eventos, sincronizações e integrações usam identificador de correlação e idempotência quando houver reenvio possível.
- Toda mudança incompatível ou divergência em relação ao portal existente deve ser classificada como `preservar`, `defeito legado` ou `melhoria aprovada`.
- Uma fase não é considerada concluída sem testes executados, evidências registradas e validação humana do checklist.

## Quadro de acompanhamento

Status permitido: `Não iniciada`, `Em execução`, `Pronta para validação`, `Validada`, `Bloqueada`.

| Fase | Entrega | Dependência | Status técnico | Status da validação | Evidência / observações |
|---|---|---|---|---|---|
| 0 | Fundação, CI e design system | — | Validada | Validada | Ambiente, diagnóstico, correlação e tema dinâmico aprovados. |
| 1 | Contratante, organização, identidade e autorização | 0 validada | Validada | Validada | Isolamento, JWT, expiração, refresh e revogação de permissão aprovados. |
| 2 | Transação, auditoria, versão e semáforo | 1 validada | Validada | Validada | Concorrência, rollback, auditoria e expiração aprovados. |
| 3 | Barramento, outbox, jobs, eventos e observabilidade | 2 validada | Validada | Validada | Idempotência, retentativa, progresso, outbox e webhook aprovados. |
| 4 | Sincronização offline e base local | 3 validada | Validada | Validada | Protocolo, UUID, fila, conflito e revogação aprovados; persistência física por plataforma registrada como integração pendente. |
| 5 | Parâmetros, listas, classificações, regras e interfaces declarativas | 4 validada | Validada | Validada | Prioridade, vigência, empate, dependências e reversão aprovados. |
| 6 | Documentos, aprovações, comunicação, notificações e monitoramento | 5 validada | Validada | Validada | Escopo, leitura, aprovação e roteamento aprovados; provedores externos permanecem pendentes antes da produção. |
| 7 | Assistente de IA para consulta, catálogo de ferramentas e base de conhecimento | 6 validada | Validada | Validada | Ferramentas, mapa, fontes, autorização e auditoria aprovados; provedor de IA permanece pendente antes da produção. |
| 8 | Inventário funcional e migração de cadastros comerciais e produtos/variações | 0–7 validadas | Em execução | Pendente | Prioridades registradas; Cliente está em levantamento para confirmação como primeira implementação. |
| 9 | Estoque, programação e reservas | 8 validada | Não iniciada | Pendente | — |
| 10 | Catálogo, carrinho, orçamento, venda e pedido offline | 9 validada | Não iniciada | Pendente | — |
| 11 | Preço, condição, moeda, campanhas e comissão | 10 validada | Não iniciada | Pendente | — |
| 12 | Faturamento do ERP, impostos previstos, devoluções e cancelamentos | 10–11 validadas | Não iniciada | Pendente | — |
| 13 | Carteira, CRM, visitas, oportunidades e sazonalidade | 8, 10 e 11 validadas | Não iniciada | Pendente | — |
| 14 | Books, magic links, interação e pré-pedidos | 8–11 validadas | Não iniciada | Pendente | — |
| 15 | Portal do cliente e corte final do legado | 10–14, conforme escopo | Não iniciada | Pendente | — |

## Fases do core

### Fase 0 - Fundação e identidade visual

**Entregas:** monorepo, Docker, CI, convenções, testes, logs estruturados, rastreamento de correlação e design system Flutter configurável.

**Validação humana:** esta validação será agrupada ao aceite único do core, depois que as Fases 0 a 7 estiverem prontas.

### Fase 1 — Fronteiras de dados e segurança

**Entregas:** contratante, árvore organizacional, usuários, grupos, perfis, JWT, renovação de sessão, contas técnicas e autorização inicial por recurso/operação/unidade.

**Validação humana:** criar dois contratantes e confirmar isolamento; alterar permissão e confirmar bloqueio imediato da nova operação online; validar menus e API com o mesmo perfil.

### Fase 2 — Confiabilidade de alteração

**Entregas:** contexto transacional, auditoria antes/depois, versionamento otimista e semáforo, sem iniciar domínio comercial.

**Validação humana:** será executada no aceite único do core, usando uma operação técnica de demonstração.

### Fase 3 — Operações assíncronas e integração interna

**Entregas:** catálogo de serviços, contratos, outbox, jobs, retentativas, idempotência, webhook e central inicial de ocorrências técnicas.

**Validação humana:** reenviar uma operação sem duplicar efeito; acompanhar job; simular falha de worker e confirmar retomada; conferir rastreamento de correlação.

### Fase 4 — Trabalho offline

**Entregas:** banco local, carga inicial, sincronização incremental, fila local, conflitos, exclusões e revogação de dados.

**Validação humana:** executar operação desconectada e reconectar; simular reenvio e conflito; revogar acesso e confirmar proteção online e limpeza posterior no dispositivo.

### Fase 5 — Configuração e interface reutilizável

**Entregas:** listas, parâmetros com prioridade/vigência, classificações, fluxos simples e motor de menus/formulários declarativos para telas elegíveis.

**Validação humana:** publicar e reverter uma configuração; testar prioridade e empate; alterar formulário simples sem novo build.

### Fase 6 — Colaboração e governança operacional

**Entregas:** documentos, aprovação, conversas entre usuários/setores, alertas internos, comunicados, leitura/ciência, e-mail/Telegram por criticidade e monitoramento externo.

**Validação humana:** enviar mensagem restrita a setor; assumir/transferir atendimento; publicar comunicado e marcar como lido; simular incidente crítico e recuperação.

### Fase 7 — IA controlada para consulta

**Entregas:** chat autenticado, catálogo de ferramentas derivado do barramento, autorização por chamada, trilha de auditoria e recuperação autorizada de conhecimento.

**Validação humana:** consultar um dado permitido com fonte; tentar acesso a dado de outro contratante ou campo restrito; conferir que não existe escrita nem SQL livre.

## Fases de migração comercial

O inventário funcional e a escolha da primeira rotina comercial serão feitos somente depois que as Fases 0 a 7 estiverem prontas e validadas em conjunto. Cada domínio terá: mapa de comportamento atual, massa anonimizada, testes de caracterização, adaptador temporário se necessário, comparação de resultados, plano de corte e rollback.

1. Cadastros comerciais, cliente/contatos, transportadora, representante, produto e variação.
2. Estoque, depósitos, programação, alocação e reserva.
3. Catálogo, carrinho, orçamento, venda, pedido e operação offline do representante.
4. Preços, condições, câmbio, campanhas e comissão.
5. Faturamento recebido do ERP, impostos previstos, devolução e cancelamento.
6. Carteira, CRM, visitas, funil, oportunidades e inteligência comercial.
7. Books, distribuição, magic links, interação e pré-pedidos.
8. Portal do cliente e desligamento final das partes migradas do legado.

## Checklist padrão de aceite de fase

- [ ] Plano específico da fase revisado e aprovado.
- [ ] ADRs e contratos necessários publicados.
- [ ] Migrações de banco revisadas e reversíveis quando aplicável.
- [ ] Testes unitários, integração e concorrência/sincronização aplicáveis executados com sucesso.
- [ ] Análise estática, formatação e testes de contrato executados com sucesso.
- [ ] Logs, métricas e correlação revisados; não há segredo ou dado sensível indevido.
- [ ] Casos de regressão do portal atual comparados, quando a fase migrar regra existente.
- [ ] Evidências anexadas ao registro da fase.
- [ ] Validação humana executada conforme checklist específico.
- [ ] Pendências, limitações e decisão de liberar/bloquear registradas.

## Registro de validações humanas

Cada fase receberá uma seção com este formato, preenchida durante a validação:

| Item | Resultado esperado | Situação | Validado por | Data | Evidência / observação |
|---|---|---|---|---|---|
| Exemplo: F0-V01 | Ambiente sobe em máquina limpa | Pendente | — | — | — |

Valores de `Situação`: `Pendente`, `Aprovado`, `Reprovado`, `Aprovado com ressalva`, `Não aplicável`.

