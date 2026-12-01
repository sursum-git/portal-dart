# Desenho da rotina Cliente

**Data:** 30/11/2026  
**Situação:** aprovado por Tadeu em 30/11/2026; pronto para planejamento técnico  
**Responsável funcional:** Tadeu

## 1. Intenção

Criar o cadastro de Cliente como a primeira rotina comercial real da nova plataforma. A rotina deve separar corretamente dados hoje misturados no ERP, permitir trabalho no portal e no ERP, operar com auditoria e sincronização bidirecional e formar um padrão reutilizável nas próximas rotinas comerciais.

O objetivo não é copiar a implementação antiga. O resultado deve reproduzir as regras de negócio confirmadas por Tadeu e introduzir somente as melhorias explicitamente aprovadas.

## 2. Objetivos

- manter um Cliente único no portal, compartilhado pelas empresas e unidades do mesmo contratante;
- permitir criação e alteração tanto no portal quanto no ERP;
- preservar identidade interna estável por UUID mesmo antes de existir código no ERP;
- separar documentos, endereços, contatos, sócios e CNAEs em estruturas próprias;
- suportar vigência, múltiplos tipos e exceções por unidade;
- evitar perda de dados em alterações concorrentes;
- importar dados da Receita Federal como proposta sujeita a confirmação humana;
- usar segurança, auditoria, correlação, processamento assíncrono e sincronização já previstos no core;
- entregar cada bloco com banco, domínio, API, Flutter e testes.

## 3. Não objetivos e antiobjetivos

Não fazem parte desta rotina Transportadora, Produto, Depósito, estoque, preço, pedido ou faturamento. Também não será escolhido agora um fornecedor específico da Receita Federal sem conhecer contratos e limites.

Mesmo que execute, o resultado estará errado se duplicar Cliente por código de unidade, sobrescrever conflito silenciosamente, gravar valor padrão de documento como real, retirar acentos de nomes oficiais, fundir localidades ambíguas, oficializar dados da Receita sem confirmação, depender do ERP para salvar ou concentrar novamente os dados na tabela principal.

## 4. Restrições e base existente

- Backend PHP 8.4, PostgreSQL e API HTTP simples.
- Flutter com tema compartilhado e pacote de sincronização offline.
- Core com contratante, unidade, autorização, auditoria, semáforo, outbox, assíncrono, correlação e sincronização por versão.
- Classes, métodos, tabelas, campos e eventos próprios em português.
- Implantação incremental e reversível.
- Código comercial somente depois da aprovação deste desenho e do plano de implementação.

## 5. Abordagens consideradas

1. **Tudo de uma vez:** cadastro, ERP e Receita numa passagem. Menos cortes, mas risco alto e falhas difíceis de localizar.
2. **Blocos funcionais verticais:** cadastro, integração ERP e Receita; cada bloco atravessa banco, domínio, API, Flutter e testes.
3. **Integração primeiro:** prova o transporte cedo, mas congela contrato incompleto e gera retrabalho.

Tadeu escolheu a **abordagem 2**, por dar visibilidade a cada capacidade sem fragmentar a experiência final.

## 6. Entregas por bloco

### Bloco A — cadastro mestre

- Cliente e exceções por unidade;
- tipos e registros de documento;
- endereços, tipos e localidades;
- contatos, finalidades e aplicativos;
- segurança, auditoria, API, Flutter e testes;
- leitura e edição offline dentro do escopo sincronizado.

### Bloco B — ERP e conflitos

- saída assíncrona por outbox e entrada idempotente;
- vínculo UUID/identificadores externos;
- combinação de campos independentes;
- conflito explícito no mesmo campo;
- pendências, retentativas e resolução de conflitos.

### Bloco C — Receita Federal

- consulta por adaptador substituível;
- resposta original e proveniência;
- comparação, seleção e confirmação;
- sócios e CNAEs confirmados;
- envio automático ao ERP pelo fluxo do Bloco B.

## 7. Modelo funcional e de dados

Todas as tabelas comerciais possuem `contratante_id`. A unicidade vale dentro do contratante; unidades são escopos de uso e exceção, não cópias independentes do Cliente.

### 7.1 Cliente e unidade

`cliente` contém `id` UUID imutável, `contratante_id`, `codigo_erp_padrao`, `nome_abreviado`, `razao_social`, `situacao_padrao_id`, `versao`, `criado_em` e `atualizado_em`. O código pode ficar vazio enquanto a criação no ERP estiver pendente.

Na criação normal pelo portal, `nome_abreviado`, `razao_social` e unidade de origem são obrigatórios. CNPJ e código do ERP podem ficar pendentes. Registro parcial recebido do ERP é preservado como `incompleto`, mas não pode participar de operação comercial até ser completado.

`cliente_unidade` liga Cliente e unidade e armazena apenas `codigo_erp_excecao` e `situacao_excecao_id` quando divergirem do padrão. Na leitura, exceção prevalece sobre padrão. Divergência recebida do ERP cria a exceção automaticamente com auditoria.

O Cliente é pesquisável em todas as unidades autorizadas do contratante, mas nasce habilitado somente na unidade que o criou ou na unidade de origem da mensagem do ERP. O uso nas demais unidades depende de habilitação explícita ou de mensagem do ERP para aquela unidade.

`situacao_cliente` é um cadastro configurável e inativável. Situação já usada não é apagada fisicamente. O comportamento mínimo distingue:

- `ativo`: disponível para operações comerciais;
- `bloqueado`: preservado e sincronizado, mas impedido de participar de novas operações;
- `inativo`: indisponível para novas operações e mantido no histórico;
- `incompleto`: recebido parcialmente e indisponível até completar os dados mínimos.

Não existe exclusão física depois que o Cliente foi integrado ou possui histórico. Rascunho nunca integrado pode ser cancelado logicamente. Bloqueio, inativação, cancelamento e reativação exigem permissão e auditoria.

### 7.2 Documentos

`tipo_documento` mantém código, nome, máscara, `enviar_com_mascara`, valor padrão e situação. `cliente_documento` mantém Cliente, tipo, valor puro, `inicio_em`, `fim_em`, origem e auditoria.

- vários documentos do mesmo tipo são permitidos em períodos diferentes;
- períodos do mesmo Cliente/tipo não se sobrepõem;
- fim vazio significa vigente;
- máscara é aplicada na apresentação e conforme o tipo na integração;
- valor padrão é calculado na leitura/integração, nunca persistido como documento fictício;
- valores especiais como `ISENTO` não precisam obedecer máscara numérica.

Documento vigente oferece duas ações distintas: `corrigir`, que mantém a vigência e registra a alteração na auditoria, e `substituir`, que encerra a vigência anterior e cria outro registro.

### 7.3 Endereços e localidades

`cliente_endereco` contém IDs de país, estado, cidade e bairro, CEP, logradouro, número, complemento, `sem_numero`, `cep_generico`, latitude, longitude, início, fim, origem e auditoria.

Com `sem_numero`, o número fica vazio. Com `cep_generico`, os dados individuais podem ser informados manualmente sem substituição por resultado genérico.

`tipo_endereco` é configurável e inativável. `cliente_endereco_tipo` permite vários tipos simultâneos. Vários endereços vigentes do mesmo tipo são aceitos, mas somente um pode ser padrão por Cliente/tipo.

Endereço vigente também diferencia correção de dados da substituição efetiva do endereço. Correção mantém o período com auditoria; substituição encerra o anterior e abre nova vigência.

`pais`, `estado`, `cidade` e `bairro` usam ID interno. O nome oficial preserva acentos e espaços; um valor normalizado separado serve à busca. Cidade usa código IBGE quando disponível. `equivalencia_localidade_origem` relaciona códigos/nomes do ERP, Receita e API de CEP. Ambiguidade exige confirmação e nunca fusão automática.

### 7.4 Contatos

Cada `cliente_contato` representa um único meio: tipo (e-mail, telefone etc.), valor, início, fim, origem e auditoria.

`tipo_contato` representa finalidade fiscal, comercial, financeira etc. `cliente_contato_tipo` permite finalidades simultâneas. `aplicativo_comunicacao` e `cliente_contato_aplicativo` permitem vários aplicativos ou redes no mesmo contato. Catálogos são configuráveis e inativáveis.

Vários contatos vigentes da mesma finalidade podem receber a comunicação simultaneamente. Um deles pode ser marcado como principal por finalidade para integrações que aceitem somente um destinatário. Correção mantém o período e gera auditoria; substituição encerra o contato anterior e cria outro.

### 7.5 Receita Federal

`consulta_receita_federal` registra solicitação, provedor, horário, CNPJ, situação, correlação e resposta original. `proposta_dado_receita` guarda valores recebidos, correspondência com o atual e decisão do usuário.

Nada atualiza o Cliente diretamente. A confirmação auditada registra antes, depois, usuário, horário, fonte e correlação. `cliente_socio`, `cnae` e `cliente_cnae` guardam o conjunto confirmado com início e fim de vigência e vínculo à consulta de origem. A resposta bruta permanece mesmo quando parcialmente rejeitada.

## 8. Sincronização bidirecional

### Identidade e fluxo

- `identificador_integracao` relaciona UUID a sistema, unidade e código externo;
- toda entrada tem chave idempotente;
- mesma chave/carga reutiliza o resultado; mesma chave com outra carga gera erro;
- gravação e `evento_outbox` ocorrem na mesma transação;
- falha do ERP não desfaz gravação válida; fica pendente e visível;
- adaptador de entrada valida identidade técnica, contratante, unidade, idempotência e versão.

Quando ainda não existir vínculo, a identificação segue esta ordem: vínculo externo conhecido; correlação de uma criação iniciada no portal; código do ERP na unidade de origem; CNPJ vigente único dentro do contratante. Resultado ambíguo exige vínculo manual. O sistema nunca mescla Clientes automaticamente.

### Combinação e conflito

Proposta técnica: versão por campo mutável e último ponto comum portal/ERP.

- campos diferentes alterados depois do ponto comum são combinados;
- o mesmo campo alterado nos dois lados cria `conflito_sincronizacao`;
- conflito guarda valor-base, portal, ERP, versões, horários e origem;
- usuário autorizado escolhe um valor ou informa outro;
- resolução é auditada e sincronizada aos dois lados;
- para documentos, endereços e contatos, o registro filho é a unidade de conflito.

## 9. API proposta

Contratos OpenAPI serão versionados antes do código. Rotas conceituais: coleção/detalhe de Clientes; sub-recursos de unidades, documentos, endereços e contatos; histórico; estado das integrações; consulta/resolução de conflitos; consulta/confirmacão da Receita; catálogos e localidades.

Escritas exigem idempotência e versão esperada. Respostas incluem correlação, versão e situação de integração.

## 10. Interface Flutter

- lista com busca por nome, razão social, código ERP e documento;
- filtros por situação, unidade e sincronização;
- cadastro com resumo e áreas separadas para unidades, documentos, endereços e contatos;
- indicação clara de valor herdado e exceção;
- estados `sincronizado`, `pendente`, `com_erro` e `em_conflito`;
- comparação lado a lado para conflito;
- Receita com valores atual/recebido, seleção individual, sócios, CNAEs e confirmação única.

## 11. Offline

- UUID pode ser criado no dispositivo antes do ERP;
- operações carregam `operacao_id` e `versao_base`;
- leitura/edição respeitam o escopo sincronizado;
- conflito retorna pendente para resolução online;
- consulta à Receita exige rede, mas não impede editar o cadastro;
- catálogos inativos continuam exibindo históricos.

## 12. Segurança, auditoria e observabilidade

Permissões distintas: consultar, criar/alterar, manter catálogos, ver histórico, resolver conflito, consultar Receita, confirmar Receita e reprocessar integração.

Toda escrita registra contratante, identidade, programa, IP/equipamento quando disponível, correlação, origem, versões, antes e depois. Logs técnicos não expõem documentos ou dados de sócios sem necessidade.

## 13. Testes e regressão

Cada bloco exige testes de domínio, PostgreSQL, repositório, API, autorização, auditoria, contrato OpenAPI, Dart, offline, idempotência, retentativa e concorrência. A matriz detalhada fica em `docs/migracao/rotinas/LEG-001-cliente.md`.

## 14. Implantação e rollback

- migrações aditivas;
- ativação por bloco e contratante;
- integração primeiro em observação, depois envio controlado e operação normal;
- eventos reprocessáveis;
- rollback desativa bloco e worker sem apagar dados;
- divergências são classificadas antes de corrigidas.

## 15. Decisões deixadas ao implementador

Não mudam a regra funcional: organização interna de controladores/serviços/repositórios; biblioteca Unicode; formato dos adaptadores; paginação, índices e lotes; cache de catálogos; composição visual exata usando o tema compartilhado.

## 16. Decisões confirmadas após a revisão

Tadeu confirmou em 30/11/2026:

1. identificação do ERP na ordem vínculo, correlação, código por unidade e CNPJ único; ambiguidade vai para vínculo manual;
2. Cliente pesquisável no contratante e habilitado inicialmente apenas na unidade de origem;
3. ativo, bloqueado, inativo e incompleto com exclusão somente lógica e reativação auditada;
4. ações separadas de correção e substituição para dados com vigência;
5. nome abreviado, razão social e unidade obrigatórios na criação normal; CNPJ e código ERP podem ficar pendentes;
6. vários contatos podem receber simultaneamente e um pode ser principal por finalidade;
7. sócios e CNAEs mantêm histórico de vigência e vínculo com a consulta de origem.

Não restam decisões funcionais conhecidas que impeçam o planejamento. Tadeu aprovou o desenho completo em 30/11/2026.
