# Fase 8 — Inventário funcional e primeira rotina comercial

**Objetivo:** documentar as rotinas comerciais reais e migrar a primeira fatia vertical de baixo risco, sem copiar o código-fonte anterior nem presumir regras não informadas.

**Pré-condição:** Fases 0 a 7 validadas. Ressalvas de integração externa continuam registradas para conclusão antes da produção.

## Regras da fase

- A fonte funcional é a regra informada e validada por Tadeu, complementada por evidência operacional quando disponível.
- Toda diferença recebe a classificação `preservar`, `defeito legado` ou `melhoria aprovada`.
- Classes, métodos, tabelas, campos e eventos próprios permanecem em português.
- A primeira implementação deve ser uma fatia completa: banco, domínio, API, segurança, auditoria, sincronização quando aplicável, Flutter e testes.
- Não iniciar estoque, preço, pedido ou faturamento como dependência oculta de um cadastro simples.

## Etapas

### 8.1 — Levantamento funcional

- [x] Receber a lista inicial de rotinas e prioridades: Cliente, Transportadora, Produto e Depósitos.
- [ ] Preencher um inventário por rotina com objetivo, entradas, saídas, regras, mensagens, permissões, dados e integrações.
- [ ] Registrar dúvidas sem completar lacunas por suposição.

### 8.2 — Escolha da primeira rotina

- [ ] Classificar risco, dependências, possibilidade de comparação e rollback.
- [ ] Selecionar com Tadeu uma rotina real de baixo acoplamento.
- [ ] Definir massa anonimizada e resultados esperados.

### 8.3 — Caracterização e contrato

- [ ] Criar casos de regressão antes da implementação.
- [ ] Modelar contrato OpenAPI e eventos necessários.
- [ ] Definir permissões, auditoria, concorrência e comportamento offline.

### 8.4 — Implementação vertical

- [ ] Criar migração PostgreSQL reversível.
- [ ] Implementar domínio e persistência no backend.
- [ ] Implementar API e autorização no servidor.
- [ ] Implementar interface Flutter com componentes e tema compartilhados.
- [ ] Adicionar testes PHP, Dart e de contrato.

### 8.5 — Comparação e aceite

- [ ] Comparar resultado novo com a referência funcional aprovada.
- [ ] Registrar divergências e respectivas classificações.
- [ ] Validar corte, convivência e rollback.
- [ ] Atualizar o checklist e só então escolher a rotina seguinte.

## Próximo passo

Levantar o comportamento funcional de `Cliente`, prioridade 1, antes de confirmar que ela atende aos critérios técnicos da primeira implementação.
