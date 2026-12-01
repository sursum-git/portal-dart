# Instruções permanentes do projeto portal-dart

## Continuidade entre chats

Antes de planejar, alterar ou validar qualquer parte deste projeto:

1. leia `CONTEXTO.md` na raiz;
2. consulte os documentos detalhados apontados por ele somente quando forem necessários para a tarefa;
3. preserve as decisões já confirmadas por Tadeu;
4. não trate proposta técnica como regra de negócio aprovada.

Após qualquer alteração relevante, atualize `CONTEXTO.md` na mesma rodada. O índice deve registrar, de forma curta:

- o que foi feito;
- decisões confirmadas;
- arquivos criados ou alterados;
- testes e resultados;
- pendências de validação;
- próximo passo recomendado.

O índice é um resumo para retomada rápida. Detalhes extensos permanecem nos documentos específicos e são ligados pelo índice.

## Convenções do projeto

- Classes, métodos, tabelas, campos e eventos próprios devem usar nomes em português.
- A migração preserva regras de negócio confirmadas; não é cópia do código-fonte anterior.
- O core vem antes das rotinas comerciais.
- Mudanças devem ser entregues em blocos pequenos, com checklist técnico e pendência explícita de validação humana.
- Testes automatizados são executados pelo agente; Tadeu participa das validações visuais, funcionais e das decisões de negócio.
