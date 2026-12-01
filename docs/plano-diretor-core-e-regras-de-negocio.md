# Direção de implementação — Core antes das regras de negócio

**Projeto:** Plataforma de Gestão Comercial, Portal de Vendas e Força de Vendas  
**Data:** 27/11/2026  
**Situação:** proposta para aprovação

## Intenção

Realizar uma **migração tecnológica** de um portal comercial já validado em operação. Não se trata de descoberta ou validação de produto: as regras de negócio existentes são a referência funcional inicial e devem ser preservadas, explicitadas e cobertas por testes de regressão durante a transição.

Construir um núcleo empresarial reutilizável, seguro e testável. Os módulos comerciais serão consumidores desse núcleo e não poderão recriar autorização, auditoria, parâmetros, sincronização, processamento, comunicação ou integrações.

O resultado desejado é substituir progressivamente a tecnologia atual sem regressão funcional perceptível, ao mesmo tempo em que se remove acoplamento técnico e se abre espaço para evolução controlada.

## Decisão de abordagem

### Abordagem selecionada: core validado antes dos módulos comerciais

1. Inventariar os comportamentos, integrações e dados do portal atual; transformá-los em casos de regressão e contratos de compatibilidade.
2. Criar as capacidades estruturais do core em incrementos utilizáveis, sem revalidar em campo regras comerciais já consolidadas.
3. Formalizar contratos, decisões arquiteturais e critérios de aceite de cada capacidade.
4. Migrar cada domínio comercial com comparação de comportamento, dados e resultados contra o sistema atual, preservando regras vigentes até que uma mudança seja aprovada explicitamente.
5. Entregar módulos de negócio como fatias verticais: modelo, serviço, API, interface, segurança, auditoria, sincronização e estratégia de convivência/corte.

### Alternativas consideradas

| Alternativa | Vantagem | Problema |
|---|---|---|
| Reescrita integral e troca única | Parece simples conceitualmente | Risco alto de regressão, migração de dados e parada operacional. |
| Core completo antes de migrar qualquer rotina | Maximiza isolamento arquitetural | Adia aprendizado de compatibilidade e pode superdimensionar o núcleo. |
| Core incremental com migração por domínio — escolhida | Permite preservar o portal atual, comparar comportamentos e reduzir risco | Exige adaptadores temporários e disciplina na equivalência funcional. |

## Escopo do core por ondas

### Onda 0 — Fundação reproduzível

- Monorepo com `backend/`, `frontend/`, documentação e infraestrutura local.
- Symfony/API Platform/PHP, PostgreSQL, Valkey, Mensageria e Docker; Flutter/Dart com pacotes compartilhados.
- Convenções em português, lint, análise estática, testes, migrações, OpenAPI, CI e observabilidade básica.
- ADRs iniciais: multitenancy, fronteira modular, persistência, autenticação, filas/eventos, sincronização e estratégia Flutter.
- Inventário técnico do portal atual: telas, rotinas, regras, integrações, fontes de dados, perfis, relatórios, jobs e exceções conhecidas.
- Base de regressão da migração: casos reais anonimizados, resultados esperados, testes de contrato e critérios para comparação entre legado e novo.

**Aceite:** qualquer desenvolvedor consegue subir o ambiente, executar testes e obter uma chamada autenticada de diagnóstico; logs possuem correlação e não expõem segredos. O inventário do legado e os primeiros casos de regressão estão versionados.

### Onda 0.1 — Sistema visual e identidade parametrizável

- Pacote Flutter de design system com tokens semânticos: cores, tipografia, espaçamentos, raios, elevação, bordas, ícones, tamanhos e estados de componentes.
- Cadastro administrativo de temas por contratante, marca e, se necessário, unidade; incluir logotipo, favicon/ícone do aplicativo, paleta, contraste, modo claro/escuro e variantes de marca.
- Temas versionados, publicados e reversíveis; pré-visualização segura antes da publicação.
- Componentes visuais usam tokens, não valores de cor, raio ou fonte espalhados no código. O JSON de interfaces referencia tokens semânticos como `cor_primaria`, `acao_perigosa` e `superficie_destaque`, e não hexadecimais soltos.
- Separar identidade visual de regras de negócio e de autorização. Uma alteração de tema não concede acesso, não altera contratos e não executa código remoto.

**Aceite:** um administrador autorizado consegue criar e pré-visualizar uma variante de tema, publicar e reverter cores, formas e tipografia sem gerar novo build; os aplicativos web, mobile e desktop mantêm contraste e componentes consistentes.

### Onda 1 — Contexto e segurança

- Contratante, unidades organizacionais e resolução de escopo.
- Usuários, grupos, perfis, sessões, JWT, refresh token e contas técnicas.
- Autorização por recurso, operação, unidade e registro; bloqueios básicos e trilha de decisões.
- Listas gerais e configurações mínimas, versionadas onde aplicável.

**Aceite:** dois contratantes não acessam nem inferem dados entre si; mudança de autorização bloqueia nova operação online; API e interface obedecem à mesma política.

### Onda 2 — Confiabilidade transacional

- Contexto de transação, auditoria de antes/depois, versionamento otimista e detecção de conflito.
- Semáforo de edição com expiração e renovação.
- Integridade e trilha de alterações diretas conforme a política adotada.
- Primeira rotina migrada de baixo risco, escolhida no inventário do legado, com API e tela Flutter simples.

**Aceite:** concorrência, rollback e alterações concorrentes são reproduzidos em testes; toda alteração contém usuário, contexto, programa/build e correlação. A rotina migrada produz resultado equivalente ao legado nos cenários aprovados.

### Onda 3 — Barramento, eventos e processamento

- Catálogo de serviços, contratos tipados e validação.
- Outbox, idempotência, eventos, jobs, retentativas, consulta de progresso e webhook autenticado.
- Observabilidade operacional: logs estruturados, métricas mínimas e ocorrências técnicas.

**Aceite:** reenvio de comando não duplica efeito; falha entre banco e fila é recuperável; processamento longo não mantém requisição HTTP aberta.

### Onda 4 — Sincronização offline

- Banco local Flutter, escopo de dados por usuário/unidade, carga inicial e delta incremental.
- Fila local de operações com UUID, reenvio idempotente, conflito e propagação de exclusão/revogação.
- Política de validade de autorização offline e dados locais mínimos.

**Aceite:** uma operação criada desconectada é transmitida uma única vez; alterações concorrentes são resolvidas conforme política explícita; revogação remove dados no próximo contato e bloqueia operações online imediatamente.

### Onda 5 — Parametrização e experiência compartilhada

- Parâmetros com prioridade, vigência, origem e simulação.
- Classificações, situações e fluxo de trabalho básico.
- Motor de interface declarativa para menus e cadastros simples; componentes híbridos permanecem registrados, não interpretados como código.
- Paridade entre regras executáveis no servidor e dados disponíveis para o aplicativo offline, onde aplicável.

**Aceite:** publicação/rollback de configuração é auditada; empate de prioridade é detectado; uma configuração compatível altera formulário/menu sem novo build.

### Onda 6 — Comunicação, documentos e governança operacional

- Documentos/anexos com autorização e armazenamento abstrato.
- Mensageria persistente entre usuários e setores; notificações e central de comunicados com leitura/ciência.
- Políticas de alerta por criticidade, e-mail/Telegram e escalonamento; monitoramento externo independente.
- Aprovações reutilizáveis vinculadas a versões.

**Aceite:** conversas e anexos não ultrapassam o escopo autorizado; comunicado tem público, vigência e leitura sincronizada; alerta crítico obedece à política configurada sem alteração de código.

### Onda 7 — Assistente de IA, somente para consulta

- Catálogo de ferramentas derivado do barramento, com autorização e auditoria por chamada.
- Chat autenticado, agentes por finalidade e referências das fontes consultadas.
- Base de conhecimento autorizada; sem SQL livre, sem escrita e sem MCP inicialmente.

**Aceite:** o assistente só acessa ferramentas liberadas para o usuário; toda resposta com dado operacional é rastreável; tentativas de cruzar contratantes ou contornar permissões falham no servidor.

## Migração dos módulos de negócio

Depois das ondas 0–4, migrar os domínios comerciais na ordem abaixo. A especificação existente e o portal atual são a referência funcional; qualquer diferença encontrada deve ser classificada como comportamento legado a preservar, defeito a corrigir ou melhoria de negócio a aprovar separadamente.

Ordem proposta de análise e entrega:

1. Cadastros comerciais e organização local: cliente, contato, transportadora, representante, produto e variação.
2. Estoque e abastecimento programado: movimento, saldo, reserva, depósito e integrações de carga.
3. Catálogo, carrinho, orçamento, venda e pedido: primeira fatia operacional do representante offline.
4. Tabelas de preço, condições, moeda, campanhas e comissão.
5. Faturamento recebido do ERP, impostos previstos e devoluções/cancelamentos.
6. Carteira, CRM, oportunidades, visitas, sazonalidade e recomendações.
7. Books, distribuição por magic link e pré-pedidos.
8. Portal do cliente, após as políticas de acesso e processos correspondentes.

## Regras para avançar de etapa

- Cada etapa possui ADRs, contratos OpenAPI/eventos, migrações, testes automatizados e critérios de aceite antes de receber dependentes.
- Regra existente no portal atual não é presumida incompleta: deve ser documentada, automatizada e preservada, salvo mudança funcional explicitamente aprovada.
- Decisões realmente ausentes ou divergentes entre legado e especificação devem ser fechadas antes da modelagem física do respectivo trecho.
- Não criar tabelas ou telas comerciais artificiais para testar infraestrutura; usar a primeira rotina real de baixo risco como prova de migração.
- A nomenclatura própria permanece em português: classes em `PascalCase`, métodos em `camelCase` e tabelas/campos em `snake_case`, sem acentos.

## Estratégia de transição

1. **Mapear:** registrar comportamento atual, dados de entrada/saída, integrações e exceções por rotina.
2. **Proteger:** criar testes de caracterização e massa anonimizadas antes da reimplementação.
3. **Migrar:** implementar o domínio no novo core com adaptadores para integrações ainda legadas.
4. **Comparar:** executar os dois caminhos em paralelo onde for seguro, comparando resultados e divergências.
5. **Cortar:** liberar por perfil, contratante, unidade ou funcionalidade; manter rollback rápido para o legado enquanto necessário.
6. **Retirar:** desligar adaptadores e código legado apenas após a reconciliação definida para o domínio.

## Pontos que ainda exigem decisão antes do início técnico

1. Estratégia de isolamento de contratantes: banco compartilhado com coluna e filtros obrigatórios, esquema por contratante ou banco por contratante.
2. Provedores e políticas para autenticação federada, e-mail, Telegram, WhatsApp, arquivos e monitoramento externo.
3. Tecnologia de transporte para Messenger, limites de paralelismo, SLA e política de retentativas.
4. Política de segurança offline: validade, biometria/local PIN, criptografia e tratamento de rascunhos após revogação.
5. Ordem e estratégia de corte dos domínios do portal atual, incluindo quais rotinas podem conviver em paralelo e quais exigem troca atômica.
6. Catálogo inicial de tokens, limites de personalização por contratante e responsáveis pela publicação de temas.

