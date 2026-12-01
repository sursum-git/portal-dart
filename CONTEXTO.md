# �ndice de contexto do portal-dart

**Atualizado em:** 30/11/2026 20h (Fortaleza)  
**Regra de manuten��o:** todo chat/agente deste projeto deve ler este arquivo antes de trabalhar e atualiz�-lo depois de qualquer mudan�a relevante. Ver `AGENTS.md`.

## Objetivo do projeto

Migra��o tecnol�gica incremental de um portal comercial para backend PHP 8.4, PostgreSQL, Valkey e aplica��es Flutter reutiliz�veis em web/mobile/desktop. As regras informadas por Tadeu s�o a fonte funcional; o c�digo anterior n�o ser� copiado.

## Estado atual

| �rea | Situa��o | Evid�ncia principal |
|---|---|---|
| Core, fases 0 a 7 | Pronto tecnicamente e validado em conjunto | `docs/validacoes/fases-0-a-7.md` |
| Ambiente local | Docker, PostgreSQL, Valkey e backend funcionando | `scripts/iniciar-ambiente-local.ps1` |
| Testes do core | 20 testes PHP, 0 falhas; 2 testes Dart aprovados | `docs/validacoes/fases-0-a-7.md` |
| Tema visual | Publica��o, troca autom�tica e revers�o validadas | `docs/validacoes/fase-0.md` |
| Fase 8 | Aberta; desenho e planos t�cnicos de Cliente conclu�dos | `docs/validacoes/fase-8.md` |
| C�digo comercial da fase 8 | N�o iniciado; execu��o com agentes independentes aprovada | `docs/superpowers/specs/2026-11-30-cliente-design.md` |

## Decis�es permanentes

- Ordem inicial das rotinas: **1 Cliente, 2 Transportadora, 3 Produto, 4 Dep�sitos**.
- Cliente � um cadastro mestre por contratante, compartilhado entre empresas/unidades.
- O identificador interno � UUID e n�o depende do c�digo do ERP.
- C�digo do ERP e situa��o possuem valor padr�o no mestre e exce��o por unidade, criada automaticamente quando o ERP divergir.
- Sincroniza��o de Cliente � bidirecional: portal e ERP podem criar e alterar.
- Altera��es concorrentes em campos diferentes podem ser combinadas; no mesmo campo geram conflito expl�cito, sem sobrescrita silenciosa.
- Documentos, endere�os e contatos ficam separados do cadastro principal.
- Dados da Receita Federal entram como proposta; somente o que o usu�rio confirmar vira oficial e segue automaticamente para o ERP.
- A implementa��o de Cliente ser� dividida em tr�s blocos verticais: cadastro; integra��o ERP/conflitos; Receita Federal.
- O m�dulo de identidade visual deve permitir mudar cores e formas sem alterar telas individualmente.
- Cliente vindo do ERP � identificado por v�nculo, correla��o, c�digo da unidade e CNPJ vigente �nico; ambiguidade exige v�nculo manual.
- Cliente � pesquis�vel no contratante e nasce habilitado apenas na unidade de origem.
- Situa��es m�nimas: ativo, bloqueado, inativo e incompleto; sem exclus�o f�sica depois da integra��o.
- Dados com vig�ncia possuem a��es distintas de corre��o e substitui��o.
- Cria��o normal exige nome abreviado, raz�o social e unidade; CNPJ e c�digo ERP podem ficar pendentes.
- V�rios contatos da mesma finalidade podem receber; um pode ser principal.
- S�cios e CNAEs preservam hist�rico de vig�ncia e consulta de origem.

## Documentos de refer�ncia r�pida

- Dire��o geral: `docs/plano-diretor-core-e-regras-de-negocio.md`
- Roteiro da fase 8: `docs/superpowers/plans/2026-11-30-fase-8-inventario-cadastros.md`
- Desenho de Cliente: `docs/superpowers/specs/2026-11-30-cliente-design.md`
- Invent�rio funcional de Cliente: `docs/migracao/rotinas/LEG-001-cliente.md`
- Checklist da fase 8: `docs/validacoes/fase-8.md`
- Invent�rio de rotinas: `docs/migracao/inventario-legado.md`
- Plano do Bloco A: `docs/superpowers/plans/2026-11-30-cliente-bloco-a-cadastro.md`
- Plano do Bloco B: `docs/superpowers/plans/2026-11-30-cliente-bloco-b-integracao-erp.md`
- Plano do Bloco C: `docs/superpowers/plans/2026-11-30-cliente-bloco-c-receita-federal.md`

## Pend�ncias que exigem decis�o de Tadeu

- Autorizar a cria��o de um worktree isolado depois do commit inicial, pois o reposit�rio ainda est� na `main` sem nenhum commit.

## Ressalvas antes de produ��o

- Persist�ncia offline real no dispositivo.
- OAuth real Microsoft/Google.
- Adaptadores reais de e-mail/Telegram.
- Workers persistentes para filas/outbox.
- Provedor real de IA generativa.
- Contratos e credenciais reais do ERP e do provedor de dados da Receita Federal.

## �ltima mudan�a

- Criada a regra permanente de continuidade entre chats em `AGENTS.md`.
- Criado este �ndice central.
- Consolidado o desenho funcional de Cliente para revis�o e futura aprova��o.
- Revis�o t�cnica independente conclu�da; sete decis�es funcionais foram separadas para confirma��o de Tadeu.
- Tadeu confirmou as sete decis�es; desenho, invent�rio e regress�o foram atualizados e est�o prontos para aprova��o final.
- Tadeu aprovou o desenho completo de Cliente em 30/11/2026; planejamento t�cnico dos blocos A, B e C iniciado.
- Planos t�cnicos dos blocos A, B e C conclu�dos e autorrevisados: 24 tarefas e 139 passos verific�veis, todos com ciclo de teste e atualiza��o do contexto.
- Autorrevis�o fechou duas depend�ncias: auditoria inclui origem/IP/equipamento quando dispon�veis e o Bloco A reutiliza `BaseLocalSqlite` do core m�vel, sem criar outra persist�ncia local.
- Tadeu aprovou a execu��o com agentes independentes e exigiu su�te cumulativa, relat�rios JUnit XML e GitHub Actions; isso entrou como Task 0 do Bloco A.
- Prepara��o para reposit�rio p�blico refor�ou o `.gitignore`: perfis/cookies do Chrome em `.dart_tool`, arquivos `.env`, caches, worktrees e relat�rios locais n�o ser�o versionados.

## Pr�ximo passo

Ap�s autoriza��o, criar o commit inicial e o worktree isolado; ent�o executar a Task 0 da su�te cumulativa antes de qualquer c�digo de Cliente.
