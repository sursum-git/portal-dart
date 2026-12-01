# Validação da Fase 8

| ID | Item | Resultado esperado | Situação | Evidência/observação |
|---|---|---|---|---|
| F8-V01 | Inventário inicial | Rotinas, prioridades e responsáveis registrados sem suposições | Aprovado | Tadeu, 30/11/2026: prioridade 1 Cliente, 2 Transportadora, 3 Produto e 4 Depósitos |
| F8-V02 | Primeira rotina | Rotina real selecionada com justificativa e divisão segura | Aprovado | Tadeu aprovou em 30/11/2026 Cliente em três blocos verticais: cadastro, ERP/conflitos e Receita Federal |
| F8-V03 | Classificação | Cada comportamento marcado como `preservar`, `defeito legado` ou `melhoria aprovada` | Aprovado | Cadastro e sincronização serão preservados; separação de documentos, endereços, contatos, localidades, sócios e CNAEs é melhoria aprovada |
| F8-V04 | Regressão | Casos e resultados esperados definidos antes da implementação | Aprovado | Trinta e dois cenários registrados em `LEG-001-cliente.md`; desenho aprovado em 30/11/2026 |
| F8-V05 | Fatia vertical | Banco, domínio, API, segurança, Flutter e testes concluídos | Pendente | Implementação bloqueada até a aprovação do desenho e do plano |
| F8-V06 | Comparação | Nova rotina produz o resultado funcional aprovado | Pendente | - |
| F8-V07 | Corte e rollback | Estratégias documentadas e validadas | Pendente | Estratégia preliminar aditiva, ativação por bloco, observação antes de escrita e rollback sem apagar dados |

**Planejamento técnico:** concluído em 30/11/2026, dividido nos planos dos blocos A, B e C. Implementação ainda não iniciada.

## Blocos de Cliente

| Bloco | Conteúdo | Desenho | Implementação | Validação humana |
|---|---|---|---|---|
| A | Cliente mestre, unidade, documentos, endereços, contatos e localidades | Aprovado | Não iniciada | Pendente |
| B | Sincronização ERP, idempotência, retentativas e conflitos | Aprovado | Não iniciada | Pendente |
| C | Receita Federal, comparação, confirmação, sócios e CNAEs | Aprovado | Não iniciada | Pendente |
