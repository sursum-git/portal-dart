# Índice de contexto do portal-dart

**Atualizado em:** 30/11/2026 20h (Fortaleza)  
**Regra de manutenção:** todo chat/agente deste projeto deve ler este arquivo antes de trabalhar e atualizá-lo depois de qualquer mudança relevante. Ver `AGENTS.md`.

## Objetivo do projeto

Migração tecnológica incremental de um portal comercial para backend PHP 8.4, PostgreSQL, Valkey e aplicações Flutter reutilizáveis em web/mobile/desktop. As regras informadas por Tadeu são a fonte funcional; o código anterior não será copiado.

## Estado atual

| Área | Situação | Evidência principal |
|---|---|---|
| Core, fases 0 a 7 | Pronto tecnicamente e validado em conjunto | `docs/validacoes/fases-0-a-7.md` |
| Ambiente local | Docker, PostgreSQL, Valkey e backend funcionando | `scripts/iniciar-ambiente-local.ps1` |
| Testes do core | 20 testes PHP, 0 falhas; 2 testes Dart aprovados | `docs/validacoes/fases-0-a-7.md` |
| Tema visual | Publicação, troca automática e reversão validadas | `docs/validacoes/fase-0.md` |
| Fase 8 | Aberta; desenho e planos técnicos de Cliente concluídos | `docs/validacoes/fase-8.md` |
| Código comercial da fase 8 | Não iniciado; execução com agentes independentes aprovada | `docs/superpowers/specs/2026-11-30-cliente-design.md` |

## Decisões permanentes

- Ordem inicial das rotinas: **1 Cliente, 2 Transportadora, 3 Produto, 4 Depósitos**.
- Cliente é um cadastro mestre por contratante, compartilhado entre empresas/unidades.
- O identificador interno é UUID e não depende do código do ERP.
- Código do ERP e situação possuem valor padrão no mestre e exceção por unidade, criada automaticamente quando o ERP divergir.
- Sincronização de Cliente é bidirecional: portal e ERP podem criar e alterar.
- Alterações concorrentes em campos diferentes podem ser combinadas; no mesmo campo geram conflito explícito, sem sobrescrita silenciosa.
- Documentos, endereços e contatos ficam separados do cadastro principal.
- Dados da Receita Federal entram como proposta; somente o que o usuário confirmar vira oficial e segue automaticamente para o ERP.
- A implementação de Cliente será dividida em três blocos verticais: cadastro; integração ERP/conflitos; Receita Federal.
- O módulo de identidade visual deve permitir mudar cores e formas sem alterar telas individualmente.
- Cliente vindo do ERP é identificado por vínculo, correlação, código da unidade e CNPJ vigente único; ambiguidade exige vínculo manual.
- Cliente é pesquisável no contratante e nasce habilitado apenas na unidade de origem.
- Situações mínimas: ativo, bloqueado, inativo e incompleto; sem exclusão física depois da integração.
- Dados com vigência possuem ações distintas de correção e substituição.
- Criação normal exige nome abreviado, razão social e unidade; CNPJ e código ERP podem ficar pendentes.
- Vários contatos da mesma finalidade podem receber; um pode ser principal.
- Sócios e CNAEs preservam histórico de vigência e consulta de origem.

## Documentos de referência rápida

- Direção geral: `docs/plano-diretor-core-e-regras-de-negocio.md`
- Roteiro da fase 8: `docs/superpowers/plans/2026-11-30-fase-8-inventario-cadastros.md`
- Desenho de Cliente: `docs/superpowers/specs/2026-11-30-cliente-design.md`
- Inventário funcional de Cliente: `docs/migracao/rotinas/LEG-001-cliente.md`
- Checklist da fase 8: `docs/validacoes/fase-8.md`
- Inventário de rotinas: `docs/migracao/inventario-legado.md`
- Plano do Bloco A: `docs/superpowers/plans/2026-11-30-cliente-bloco-a-cadastro.md`
- Plano do Bloco B: `docs/superpowers/plans/2026-11-30-cliente-bloco-b-integracao-erp.md`
- Plano do Bloco C: `docs/superpowers/plans/2026-11-30-cliente-bloco-c-receita-federal.md`

## Pendências que exigem decisão de Tadeu

- Autorizar a criação de um worktree isolado depois do commit inicial, pois o repositório ainda está na `main` sem nenhum commit.

## Ressalvas antes de produção

- Persistência offline real no dispositivo.
- OAuth real Microsoft/Google.
- Adaptadores reais de e-mail/Telegram.
- Workers persistentes para filas/outbox.
- Provedor real de IA generativa.
- Contratos e credenciais reais do ERP e do provedor de dados da Receita Federal.

## Última mudança

- Criada a regra permanente de continuidade entre chats em `AGENTS.md`.
- Criado este índice central.
- Consolidado o desenho funcional de Cliente para revisão e futura aprovação.
- Revisão técnica independente concluída; sete decisões funcionais foram separadas para confirmação de Tadeu.
- Tadeu confirmou as sete decisões; desenho, inventário e regressão foram atualizados e estão prontos para aprovação final.
- Tadeu aprovou o desenho completo de Cliente em 30/11/2026; planejamento técnico dos blocos A, B e C iniciado.
- Planos técnicos dos blocos A, B e C concluídos e autorrevisados: 24 tarefas e 139 passos verificáveis, todos com ciclo de teste e atualização do contexto.
- Autorrevisão fechou duas dependências: auditoria inclui origem/IP/equipamento quando disponíveis e o Bloco A reutiliza `BaseLocalSqlite` do core móvel, sem criar outra persistência local.
- Tadeu aprovou a execução com agentes independentes e exigiu suíte cumulativa, relatórios JUnit XML e GitHub Actions; isso entrou como Task 0 do Bloco A.
- Preparação para repositório público reforçou o `.gitignore`: perfis/cookies do Chrome em `.dart_tool`, arquivos `.env`, caches, worktrees e relatórios locais não serão versionados.

## Próximo passo

Após autorização, criar o commit inicial e o worktree isolado; então executar a Task 0 da suíte cumulativa antes de qualquer código de Cliente.
