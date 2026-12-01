# ADR-001 — Fronteiras do monorepo

**Status:** Aceito  
**Data:** 28/11/2026

## Decisão

O projeto será mantido em um monorepo com aplicações independentes em `backend/` e `frontend/`, contratos de integração em `contratos/openapi/` e documentação de migração em `docs/migracao/`.

Não serão criadas bibliotecas de domínio vazias. Um módulo compartilhado só será extraído quando houver um consumidor concreto.

## Consequência

Os contratos e os limites entre frontend, backend e integrações ficam explícitos, mas as aplicações podem evoluir e ser testadas separadamente.
