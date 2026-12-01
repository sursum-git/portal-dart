# Validação da Fase 8

| ID | Item | Resultado esperado | Situação | Evidência/observação |
|---|---|---|---|---|
| F8-V01 | Inventário inicial | Rotinas, prioridades e responsáveis registrados sem suposições | Aprovado | Tadeu, 30/11/2026: prioridade 1 Cliente, 2 Transportadora, 3 Produto e 4 Depósitos |
| F8-V02 | Primeira rotina | Rotina real selecionada com justificativa e divisão segura | Aprovado | Tadeu aprovou em 30/11/2026 Cliente em três blocos verticais: cadastro, ERP/conflitos e Receita Federal |
| F8-V03 | Classificação | Cada comportamento marcado como `preservar`, `defeito legado` ou `melhoria aprovada` | Aprovado | Cadastro e sincronização serão preservados; separação de documentos, endereços, contatos, localidades, sócios e CNAEs é melhoria aprovada |
| F8-V04 | Regressão | Casos e resultados esperados definidos antes da implementação | Aprovado | Trinta e dois cenários registrados em `LEG-001-cliente.md`; desenho aprovado em 30/11/2026 |
| F8-V05 | Fatia vertical | Banco, domínio, API, segurança, Flutter e testes concluídos | Aprovado tecnicamente | Bloco A implementado nas Tasks 1 a 9; [GitHub Actions #52](https://github.com/sursum-git/portal-dart/actions/runs/46691442776) |
| F8-V06 | Comparação | Nova rotina produz o resultado funcional aprovado | Parcial | 21 dos 32 casos possuem cobertura automatizada no Bloco A; comparação visual e validação humana permanecem pendentes |
| F8-V07 | Corte e rollback | Estratégias documentadas e validadas | Parcial | Estratégia aditiva e rollback sem apagar dados documentados; corte real e retorno operacional ainda não foram executados |

**Planejamento técnico:** concluído em 30/11/2026, dividido nos planos dos blocos A, B e C.

## Blocos de Cliente

| Bloco | Conteúdo | Desenho | Implementação | Validação humana |
|---|---|---|---|---|
| A | Cliente mestre, unidade, documentos, endereços, contatos e localidades | Aprovado | Concluída tecnicamente em 01/12/2026 | Pendente |
| B | Sincronização ERP, idempotência, retentativas e conflitos | Aprovado | Não iniciada | Pendente |
| C | Receita Federal, comparação, confirmação, sócios e CNAEs | Aprovado | Não iniciada | Pendente |

## Evidência técnica do Bloco A

Comando único:

```powershell
./scripts/validar-cliente-bloco-a.ps1
```

O comando aplica as migrações, executa a regressão PHP e PHPUnit, analisa e testa todos os projetos Flutter, valida os contratos OpenAPI, consulta `/api/diagnostico` e executa um smoke autenticado de listar, criar e consultar Cliente.

Resultado da execução nº 52 em 01/12/2026:

- PostgreSQL 17 com as nove migrações aplicadas;
- 110 testes PHP próprios sem falhas;
- 27 testes PHPUnit e 69 asserções sem falhas;
- análises e testes Flutter aprovados;
- contratos OpenAPI válidos;
- smoke HTTP com JWT, unidade e permissões reais aprovado;
- relatório JUnit: 156 aprovados, zero ignorados e zero falhas.

## Limites ainda abertos

- A lista e o formulário Flutter precisam de validação humana visual.
- O navegador ainda usa armazenamento em memória; a persistência durável web por WASM/IndexedDB fica antes da produção.
- Integração ERP/conflitos pertence ao Bloco B.
- Receita Federal, sócios e CNAEs pertencem ao Bloco C.
- O corte e o rollback precisam ser ensaiados em ambiente controlado antes da produção.
