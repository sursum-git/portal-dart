# LEG-001 — Cliente

## Identificação

- **Prioridade:** 1
- **Responsável funcional:** Tadeu
- **Fonte:** regras informadas e confirmadas por Tadeu; sem cópia do código-fonte anterior
- **Classificação:** preservar cadastro e sincronização; melhoria aprovada para separação e organização dos dados
- **Situação:** Bloco A implementado e validado tecnicamente; Blocos B e C pendentes
- **Desenho detalhado:** `docs/superpowers/specs/2026-11-30-cliente-design.md`

## Resultado esperado

Manter um Cliente mestre por contratante, compartilhado entre unidades, criado ou alterado no portal ou no ERP e sincronizado sem duplicidade nem perda silenciosa de alterações.

## Regras confirmadas

### Cliente e unidades

- `id` interno UUID, independente do ERP;
- campos principais: código do ERP, nome abreviado e razão social;
- código do ERP e situação possuem padrão no Cliente;
- unidade herda o padrão e grava somente exceções;
- divergência recebida do ERP cria exceção automaticamente e com auditoria.

### Documentos

- tabela própria e cadastro configurável de tipos;
- máscara e indicador de envio com máscara no tipo;
- valor padrão somente quando ausente, sem persistir valor fictício;
- valor real armazenado sem máscara;
- vários registros do mesmo tipo em intervalos diferentes;
- início obrigatório, fim opcional e proibição de sobreposição por Cliente/tipo;
- valores especiais, como `ISENTO`, não são obrigados a obedecer máscara numérica.

### Endereços

- tabela própria e vários endereços por Cliente;
- país, CEP, estado, cidade, bairro, logradouro, número e complemento;
- latitude e longitude;
- opção sem número;
- opção de CEP genérico/múltiplos logradouros com preenchimento individual;
- estado, cidade e bairro são cadastros por ID interno;
- nome oficial preserva acentos e espaços; comparação usa valor normalizado separado;
- código IBGE para cidade quando disponível e equivalências por origem;
- ambiguidade exige confirmação do usuário;
- início obrigatório e fim vazio para vigente;
- vários endereços vigentes do mesmo tipo;
- somente um padrão por Cliente e tipo;
- o mesmo endereço pode ter vários tipos simultaneamente;
- tipos são configuráveis e inativáveis.

### Contatos

- cada registro representa um único meio, como e-mail ou telefone;
- início obrigatório e fim opcional;
- várias finalidades simultâneas, como fiscal, comercial e financeiro;
- vários aplicativos ou redes associados ao meio;
- finalidades e aplicativos são catálogos configuráveis e inativáveis.

### Receita Federal

- consulta traz dados cadastrais, sócios e CNAEs;
- resposta entra como proposta comparada ao cadastro atual;
- usuário escolhe e confirma o que vale;
- somente o confirmado vira oficial;
- confirmação é auditada e enviada automaticamente ao ERP;
- resposta original e proveniência são preservadas.

### Sincronização

- bidirecional para criação e alteração;
- operações idempotentes;
- mudanças concorrentes em campos diferentes podem ser combinadas;
- mudanças no mesmo campo geram conflito explícito;
- conflito nunca é resolvido por sobrescrita silenciosa.

## Estratégia escolhida

Implementação em blocos funcionais verticais:

1. cadastro mestre, documentos, endereços, contatos e localidades;
2. integração ERP, retentativas e conflitos;
3. Receita Federal, comparação e confirmação.

Cada bloco inclui banco, domínio, API, segurança, auditoria, Flutter e testes.

## Regressão mínima

| Caso | Cenário | Resultado esperado | Situação |
|---|---|---|---|
| REG-CLI-001 | Criar no portal | UUID é criado, gravação independe do ERP e integração fica rastreável | Automatizado no Bloco A |
| REG-CLI-002 | Criar no ERP | Cliente é recebido sem duplicar cadastro existente | Pendente |
| REG-CLI-003 | Alterar no portal | Mudança segue ao ERP com idempotência | Pendente |
| REG-CLI-004 | Alterar no ERP | Mudança válida chega ao portal com auditoria | Pendente |
| REG-CLI-005 | Alterar campos diferentes nos dois lados | Valores são combinados automaticamente | Pendente |
| REG-CLI-006 | Alterar o mesmo campo nos dois lados | Conflito explícito é criado; nenhum valor é perdido | Pendente |
| REG-CLI-007 | ERP envia código diferente por unidade | Exceção de unidade é criada e auditada | Pendente |
| REG-CLI-008 | Documento ausente com valor padrão | Padrão é retornado sem criar documento fictício | Automatizado no Bloco A |
| REG-CLI-009 | Tipo exige máscara na integração | Valor é enviado com a máscara configurada | Automatizado no Bloco A |
| REG-CLI-010 | Tipo não exige máscara | Valor é enviado sem caracteres da máscara | Automatizado no Bloco A |
| REG-CLI-011 | Documentos do mesmo tipo sem sobreposição | Ambos são preservados nos seus períodos | Automatizado no Bloco A |
| REG-CLI-012 | Documento sobrepõe período do mesmo tipo | Gravação é recusada com mensagem clara | Automatizado no Bloco A |
| REG-CLI-013 | Padrão `ISENTO` com máscara numérica | `ISENTO` é retornado sem falha ou persistência fictícia | Automatizado no Bloco A |
| REG-CLI-014 | Documento informado com máscara | Armazena puro e apresenta mascarado | Automatizado no Bloco A |
| REG-CLI-015 | Endereço vigente sem número | Aceita flag e mantém número vazio | Automatizado no Bloco A |
| REG-CLI-016 | CEP genérico | Permite informar logradouro individual sem substituição indevida | Automatizado no Bloco A |
| REG-CLI-017 | Dois endereços vigentes do mesmo tipo | Ambos são aceitos, apenas um pode ser padrão | Automatizado no Bloco A |
| REG-CLI-018 | Um endereço com vários tipos | Vínculos simultâneos são preservados | Automatizado no Bloco A |
| REG-CLI-019 | Localidade chega com variação de acento/espaço | Equivalência inequívoca encontra ID sem alterar nome oficial | Automatizado no Bloco A |
| REG-CLI-020 | Localidade é ambígua | Usuário deve confirmar; não ocorre fusão automática | Automatizado no Bloco A |
| REG-CLI-021 | Contato tem várias finalidades | Um meio atende simultaneamente às finalidades selecionadas | Automatizado no Bloco A |
| REG-CLI-022 | Contato tem vários aplicativos | Associações são preservadas sem duplicar o contato | Automatizado no Bloco A |
| REG-CLI-023 | Receita retorna dados diferentes | Nada oficial muda antes da confirmação | Pendente |
| REG-CLI-024 | Usuário confirma parte da Receita | Somente itens escolhidos são aplicados, auditados e enviados ao ERP | Pendente |
| REG-CLI-025 | Mesma mensagem de integração é repetida | Resultado anterior é reutilizado sem duplicação | Pendente |
| REG-CLI-026 | ERP envia Cliente sem vínculo conhecido | Aplica ordem de identificação e envia ambiguidade para vínculo manual | Pendente |
| REG-CLI-027 | Cliente é criado numa unidade | Fica pesquisável no contratante e habilitado apenas na unidade de origem | Automatizado no Bloco A |
| REG-CLI-028 | Cliente é bloqueado ou inativado | Histórico permanece e novas operações são impedidas | Automatizado no Bloco A |
| REG-CLI-029 | Usuário corrige ou substitui dado vigente | Correção preserva período; substituição encerra e abre nova vigência | Automatizado no Bloco A |
| REG-CLI-030 | Cliente é criado no portal | Exige nome abreviado, razão social e unidade; aceita CNPJ/código ERP pendentes | Automatizado no Bloco A |
| REG-CLI-031 | Há vários contatos fiscais vigentes | Todos podem receber e um pode ser principal quando exigido | Automatizado no Bloco A |
| REG-CLI-032 | Nova consulta altera sócios ou CNAEs | Conjunto anterior é encerrado e o novo mantém origem e vigência | Pendente |


## Evidência do Bloco A

- Validador único: `scripts/validar-cliente-bloco-a.ps1`.
- Execução técnica: [GitHub Actions #52](https://github.com/sursum-git/portal-dart/actions/runs/46691442776).
- Resultado: 156 testes aprovados, zero ignorados e zero falhas.
- O smoke HTTP usou JWT e permissões persistidas para listar, criar e consultar Cliente no PostgreSQL 17.
- Os 21 casos marcados como automatizados pertencem ao cadastro do Bloco A. Casos de ERP/conflitos e Receita Federal permanecem pendentes nos Blocos B e C.
- A validação humana da interface e a comparação visual ainda não foram realizadas.

## Decisões confirmadas após revisão

- identificação na ordem vínculo, correlação, código ERP por unidade e CNPJ vigente único; ambiguidade exige vínculo manual;
- Cliente pesquisável no contratante e habilitado inicialmente apenas na unidade de origem;
- nome abreviado, razão social e unidade obrigatórios na criação normal;
- correção preserva a vigência com auditoria; substituição encerra e cria outro registro;
- vários contatos da mesma finalidade podem receber; um pode ser principal;
- ativo, bloqueado, inativo e incompleto, sem exclusão física depois da integração;
- sócios e CNAEs mantêm histórico e origem da consulta.

## Corte e rollback

- migrações aditivas e ativação por bloco;
- integração inicia em modo de observação;
- rollback desativa interface e workers, sem apagar cadastros ou eventos;
- corte definitivo somente depois da comparação funcional e aprovação no checklist da fase 8.
