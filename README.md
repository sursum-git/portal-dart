# Plataforma de Gest�o Comercial

Migra��o tecnol�gica incremental do portal comercial existente.

## Estrutura

- `backend/`: n�cleo e APIs PHP.
- `frontend/`: aplica��es e pacotes Flutter.
- `contratos/openapi/`: contratos de integra��o versionados.
- `docs/migracao/`: invent�rio do portal existente e matriz de regress�o.

## Ambiente local

No PowerShell, a partir da raiz do projeto, execute:

```powershell
.\scripts\iniciar-ambiente-local.ps1
```

O script cria `.env` somente se ele ainda n�o existir, gera credenciais aleat�rias locais, inicia o Compose e valida `GET /api/diagnostico`. Ele n�o altera um `.env` j� criado.

## Verifica��o t�cnica do core

O script de inicializa��o aplica as migra��es, executa os testes PHP e valida `GET /api/core/capacidades`. O checklist humano conjunto est� em `docs/validacoes/fases-0-a-7.md`.

Sem Docker, os testes port�veis podem ser executados assim:

```powershell
cd backend
php tests/executar_core.php

cd ..\frontend\packages\sincronizacao_offline
C:\Users\tasil\develop\flutter\bin\cache\dart-sdk\bin\dart.exe test\executar_sem_dependencias.dart
```

## Flutter

Para instalar o SDK Flutter est�vel no diret�rio `C:\Users\tasil\develop\flutter` e adicionar o bin�rio ao `PATH` do usu�rio, execute uma vez:

```powershell
.\scripts\instalar-flutter.ps1
```

Depois, abra outro terminal e confirme com `flutter doctor`.

