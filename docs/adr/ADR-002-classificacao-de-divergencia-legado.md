# ADR-002 — Classificação obrigatória de divergências do legado

**Status:** Aceito

## Contexto

O portal atual possui regras de negócio validadas em operação, consolidadas na especificação funcional e nas decisões do projeto. A migração é uma reconstrução tecnológica, não uma cópia do código anterior. Durante a implementação podem surgir comportamentos estranhos, limitações ou inconsistências que não devem ser corrigidos silenciosamente.

## Decisão

Toda diferença identificada entre o portal atual e a nova plataforma deve receber uma destas classificações antes do corte:

- `preservar`: comportamento continua igual porque é regra validada;
- `defeito legado`: comportamento não será reproduzido; exige descrição, impacto e aprovação;
- `melhoria aprovada`: mudança deliberada, com responsável, critério de aceite e plano de retorno.

## Consequências

- Nenhuma divergência pode ficar implícita em código ou teste.
- A matriz de regressão deve apontar a classificação e a evidência da decisão.
- O corte de uma rotina é bloqueado quando houver divergência sem classificação.
