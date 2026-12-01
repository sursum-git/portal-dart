# Inventário do portal atual

Este inventário registra os comportamentos comerciais já validados que serão preservados ou deliberadamente evoluídos. A fonte de verdade é a especificação funcional aprovada e as decisões registradas durante o projeto; o código-fonte do portal anterior não será copiado nem é pré-requisito para a migração.

## Situação do inventário

A Fase 8 foi aberta em 30/11/2026 após a validação conjunta das Fases 0 a 7. Tadeu informou a ordem inicial das rotinas comerciais. `Cliente` foi aberta como primeira rotina em levantamento, mas seus campos, comportamentos e regras ainda serão documentados. Nenhuma regra será presumida.

## Prioridades informadas

| Prioridade | ID | Rotina | Domínio | Risco | Classificação | Situação |
|---:|---|---|---|---|---|---|
| 1 | LEG-001 | Cliente | Cadastros comerciais | A definir | A definir após levantamento | Em levantamento |
| 2 | LEG-002 | Transportadora | Cadastros comerciais | A definir | A definir após levantamento | Aguardando LEG-001 |
| 3 | LEG-003 | Produto | Catálogo | A definir | A definir após levantamento | Aguardando LEG-001 |
| 4 | LEG-004 | Depósitos | Estoque | A definir | A definir após levantamento | Aguardando LEG-001 |

## Critérios para a primeira migração

- requisito funcional aprovado e resultado comercial observável;
- baixo acoplamento com estoque, preço, pedido e faturamento;
- dados de teste conhecidos;
- rollback possível sem perda de dados;
- resultado comparável lado a lado com o legado.

## Decisão de sequenciamento

As Fases 0 a 7 foram validadas. Tadeu definiu `Cliente` como prioridade 1, seguida de `Transportadora`, `Produto` e `Depósitos`. A confirmação de `Cliente` como primeira implementação ocorrerá após o levantamento de risco, dependências, regressão e rollback.

