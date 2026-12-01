# Validação conjunta do core — Fases 0 a 7

Esta validação só deve começar depois que o ambiente aplicar as migrações `001` a `008`, executar os testes técnicos e confirmar oito capacidades em `GET /api/core/capacidades`.

Situações: `Pendente`, `Aprovado`, `Reprovado` e `Aprovado com ressalva`.

| ID | Fase | O que validar | Resultado esperado | Situação | Evidência/observação |
|---|---:|---|---|---|---|
| VC-001 | 0 | Iniciar ambiente limpo | PostgreSQL, Valkey e API iniciam; migrações `001` a `008` são aplicadas | Aprovado | Tadeu, 29/11/2026: Compose saudável; oito migrações aplicadas; 20 testes sem falhas |
| VC-002 | 0 | Diagnóstico e correlação | API responde HTTP 200, gera `X-Correlacao` e não revela segredo | Aprovado | Tadeu, 29/11/2026: diagnósticos `situacao=ok`, com correlações distintas; oito capacidades prontas tecnicamente |
| VC-003 | 0 | Publicar e reverter tema | Cores e formas mudam e retornam sem novo build | Aprovado | Tadeu, 29/11/2026: tema alternativo publicado e tema original restaurado; ambos atualizaram automaticamente, sem F5 e sem novo build |
| VC-004 | 1 | Isolamento de contratantes | Usuário de um contratante não acessa nem infere dados do outro | Aprovado | Automático, 30/11/2026: isolamento por contratante e unidade aprovado |
| VC-005 | 1 | Permissão imediata | Remover permissão bloqueia nova operação mesmo com token ainda válido | Aprovado | Automático, 30/11/2026: revogação imediata aprovada |
| VC-006 | 1 | Sessão | Token adulterado/expirado e refresh reutilizado são recusados | Aprovado | Automático, 30/11/2026: adulteração, expiração e reutilização recusadas; Fase 1 com 3/3 testes |
| VC-007 | 2 | Alteração concorrente | Versão obsoleta é recusada, preservando o registro atual | Aprovado | Automático, 30/11/2026: conflito otimista aprovado |
| VC-008 | 2 | Auditoria e rollback | Antes/depois, usuário, programa e correlação são registrados; falha reverte a operação | Aprovado | Automático, 30/11/2026: trilha e reversão aprovadas |
| VC-009 | 2 | Semáforo | Segundo usuário é avisado; renovação e expiração liberam corretamente | Aprovado | Automático, 30/11/2026: proteção, renovação e expiração aprovadas; Fase 2 com 3/3 testes |
| VC-010 | 3 | Idempotência | Reenvio devolve o mesmo processamento sem repetir efeito | Aprovado | Automático, 30/11/2026: um único efeito para submissão repetida |
| VC-011 | 3 | Retentativa e progresso | Falha transitória é retomada e situação/progresso podem ser consultados | Aprovado | Automático, 30/11/2026: três tentativas, conclusão e progresso 100% consultáveis |
| VC-012 | 3 | Webhook | Conclusão gera entrega com assinatura HMAC verificável | Aprovado | Automático, 30/11/2026: assinatura válida e corpo adulterado recusado; Fase 3 com 2/2 testes |
| VC-013 | 4 | Operar desconectado | Operação fica na fila local com UUID e é enviada uma única vez | Aprovado com ressalva | Automático, 30/11/2026: UUID v4, fila e idempotência aprovados; persistência física por plataforma ainda será integrada |
| VC-014 | 4 | Conflito | Cliente recebe versão e dados atuais para tratamento explícito | Aprovado | Automático, 30/11/2026: conflito devolve versão e dados do servidor |
| VC-015 | 4 | Revogação | Próximo delta remove do dispositivo o dado cujo acesso foi retirado | Aprovado | Automático, 30/11/2026: revogação apaga registro local; Fase 4 com 2/2 testes PHP e 2/2 Dart |
| VC-016 | 5 | Parâmetro | Prioridade, vigência, `todos` e dependências produzem resultado explicado | Aprovado | Automático, 30/11/2026: resolução e explicação aprovadas |
| VC-017 | 5 | Empate | Regras empatadas geram erro explícito, sem escolha silenciosa | Aprovado | Automático, 30/11/2026: empate recusado explicitamente |
| VC-018 | 5 | Interface declarativa | Publicar/reverter muda formulário permitido sem aceitar script | Aprovado | Automático, 30/11/2026: publicação, reversão e bloqueio de script aprovados; Fase 5 com 3/3 testes |
| VC-019 | 6 | Comunicação | Conversa e documento ficam restritos ao público autorizado | Aprovado | Automático, 30/11/2026: público, setor e contratante protegidos |
| VC-020 | 6 | Comunicado | Público e vigência são respeitados; leitura fica registrada | Aprovado | Automático, 30/11/2026: visibilidade, vigência e leitura aprovadas |
| VC-021 | 6 | Aprovação | Decisão só vale para aprovador autorizado e versão solicitada | Aprovado | Automático, 30/11/2026: aprovação vinculada à versão e ao contratante |
| VC-022 | 6 | Alerta | Criticidade seleciona corretamente e-mail e/ou Telegram | Aprovado com ressalva | Automático, 30/11/2026: roteamento aprovado; adaptadores e credenciais reais dos provedores ainda serão integrados |
| VC-023 | 7 | Consulta por IA | Solicitação conhecida usa ferramenta autorizada e informa fontes | Aprovado com ressalva | Automático, 30/11/2026: mapa, ferramenta, fontes e auditoria aprovados; provedor generativo ainda não escolhido |
| VC-024 | 7 | Limites da IA | Escrita, SQL livre e acesso cruzado são recusados e auditados | Aprovado | Automático, 30/11/2026: escrita, SQL livre e cruzamento recusados; Fase 7 com 3/3 testes |
| VC-025 | 0–7 | Encerramento | Pendências são registradas antes de abrir o inventário da Fase 8 | Aprovado com ressalva | Núcleo validado; integrações necessárias antes de produção estão registradas abaixo |

## Evidências técnicas preparatórias

- PHP: `backend/tests/executar_core.php`.
- Dart: `frontend/packages/sincronizacao_offline/test/executar_sem_dependencias.dart`.
- Prontidão: `GET /api/core/capacidades`.
- Contrato: `contratos/openapi/core-capacidades.yaml`.
- Inicialização: `scripts/iniciar-ambiente-local.ps1`.

## Ressalvas de integração antes da produção

Estas ressalvas não invalidam as regras do núcleo, mas precisam ser concluídas antes da entrada em produção:

- escolher e integrar a persistência local por plataforma para a fila offline sobreviver ao fechamento do aplicativo;
- escolher e configurar os provedores de autenticação federada, inclusive Microsoft e Google;
- implementar os adaptadores reais e guardar com segurança as credenciais de e-mail, Telegram e futuros canais;
- ligar processamento, retentativas e outbox aos trabalhadores persistentes e ao transporte definitivo;
- escolher o provedor de IA, mantendo o catálogo controlado, a autorização por chamada e a auditoria já validados.

