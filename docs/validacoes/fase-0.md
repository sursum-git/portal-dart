# Validações da Fase 0

| ID | Validação | Resultado esperado | Situação | Validado por | Data | Evidência / observação |
|---|---|---|---|---|---|---|
| F0-V01 | Docker Desktop e engine | Cliente e servidor Docker se comunicam pelo contexto Linux | Aprovado | Tadeu | 28/11/2026 | `docker version`: Client 29.4.3 e Server Docker Desktop 4.73.0 / Engine 29.4.3. |
| F0-V02 | Subir ambiente do projeto | Backend, PostgreSQL e Valkey iniciam conforme Compose | Aprovado | Tadeu | 29/11/2026 | Compose construiu a imagem, PostgreSQL ficou saudável, Valkey e backend iniciaram; migração aplicada. |
| F0-V03 | Diagnóstico da API | Endpoint retorna situação e correlação, sem segredo | Aprovado | Tadeu | 29/11/2026 | Resposta HTTP validada: `situacao: ok`, versão `desenvolvimento` e UUID de correlação. |
| F0-V04 | Logs estruturados | Uma chamada gera correlação única e log correspondente | Aprovado | Tadeu | 29/11/2026 | Log `requisicao.concluida` registrou o mesmo UUID retornado por `/api/diagnostico`. |
| F0-V05 | Pré-visualizar tema | Componentes exibem cores, raios e tipografia do tema de teste | Aprovado | Tadeu | 29/11/2026 | `flutter test`: 2 testes aprovados; pré-visualização executada no Chrome com sucesso. |
| F0-V06 | Publicar e reverter tema | Cliente recebe publicação e reversão sem novo build | Aprovado | Tadeu | 29/11/2026 | Tema alternativo publicado e reversão recebida no Chrome automaticamente; cliente exibiu versão 4 sem F5 nem novo build. |
| F0-V07 | Inventário e primeira migração | Não faz parte da Fase 0; será tratado na Fase 8, após o aceite conjunto das Fases 0 a 7 | Não aplicável | Tadeu | 29/11/2026 | Decisão de sequenciamento registrada. |
