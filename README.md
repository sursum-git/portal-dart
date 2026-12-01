# Plataforma de Gestão Comercial

Migração tecnológica incremental do portal comercial existente.

## Estrutura

- `backend/`: núcleo e APIs PHP.
- `frontend/`: aplicações e pacotes Flutter.
- `contratos/openapi/`: contratos de integração versionados.
- `docs/migracao/`: inventário do portal existente e matriz de regressão.

## Ambiente local

No PowerShell, a partir da raiz do projeto, execute:

```powershell
.\scripts\iniciar-ambiente-local.ps1
```

O script cria `.env` somente se ele ainda não existir, gera credenciais aleatórias locais, inicia o Compose e valida `GET /api/diagnostico`. Ele não altera um `.env` já criado.

## Verificação técnica do core

O script de inicialização aplica as migrações, executa os testes PHP e valida `GET /api/core/capacidades`. O checklist humano conjunto está em `docs/validacoes/fases-0-a-7.md`.

Sem Docker, os testes portáveis podem ser executados assim:

```powershell
cd backend
php tests/executar_core.php

cd ..\frontend\packages\sincronizacao_offline
C:\Users\tasil\develop\flutter\bin\cache\dart-sdk\bin\dart.exe test\executar_sem_dependencias.dart
```

## Flutter

Para instalar o SDK Flutter estável no diretório `C:\Users\tasil\develop\flutter` e adicionar o binário ao `PATH` do usuário, execute uma vez:

```powershell
.\scripts\instalar-flutter.ps1
```

Depois, abra outro terminal e confirme com `flutter doctor`.

