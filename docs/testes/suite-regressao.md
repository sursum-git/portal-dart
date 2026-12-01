# Suíte de regressão cumulativa

Execute na raiz do repositório com PowerShell 7.2 ou posterior, Docker com Compose, Flutter estável e Node.js 22. O Docker precisa estar em execução e a porta 8080 deve estar disponível.

```powershell
.\scripts\executar-suite-testes.ps1
```

No GitHub Actions, o workflow de validação usa o mesmo comando em pull requests e em pushes para a branch main. A página da execução exibe o resumo JUnit e o artefato **relatorios-junit** contém os XML disponíveis, inclusive em execuções com falhas.

O script inicia os serviços, aplica as migrações e instala as dependências do Composer se estiverem ausentes. Depois executa a regressão PHP, o PHPUnit, as verificações Flutter e o lint OpenAPI. O primeiro erro encerra a execução com código diferente de zero. Em uma falha de teste Flutter, o XML é publicado antes que o script termine. Uma falha de infraestrutura ou preparação pode interromper a execução antes da geração de relatórios.

## Relatórios

| Verificação | Arquivo |
|---|---|
| Regressão PHP customizada | `outputs/testes/backend-regressao.xml` |
| PHPUnit | `outputs/testes/backend-phpunit.xml` |
| Flutter | Um `outputs/testes/flutter-*.xml` por projeto com diretório `test`, como `outputs/testes/flutter-packages-componentes_visuais.xml` |
| Análise Flutter | Um `outputs/testes/analise-flutter-*.xml` por projeto |
| Lint dos contratos | `outputs/testes/contratos-openapi.xml` |

O nome do relatório Flutter inclui o caminho do projeto relativo a `frontend`. Hífens nos nomes das pastas são escapados como `%2D` para evitar colisões. Os relatórios anteriores da suíte são removidos no início de cada execução.

O PHPUnit grava em um temporário. A suíte só publica o JUnit depois de ler o XML e converter as exceções em `failure` com as contagens ajustadas. Se o PHPUnit não concluir o XML, a suíte registra a falha da execução e o diagnóstico em um relatório válido. Os relatórios de análise Flutter e lint OpenAPI incluem a saída do comando quando há falha.

## Inclusão automática

- A regressão PHP registra os arquivos `backend/tests/Core/Fase*Test.php`, `backend/tests/Suite/*Test.php` e `backend/tests/Cliente/*Test.php`. Cada arquivo retorna uma função que recebe `SuiteCore` e registra seus casos. As classes PHPUnit ficam nos demais diretórios de `backend/tests` e são descobertas pelo `phpunit.xml`.
- Todo `pubspec.yaml` sob `frontend` habilita `flutter pub get` e `flutter analyze` para o projeto. Um diretório `test` no mesmo projeto habilita `flutter test --machine` e seu relatório JUnit.
- Todo arquivo `.yaml` ou `.yml` sob `contratos/openapi` entra no lint Redocly, incluindo contratos em subdiretórios.

O lint usa a configuração recomendada do Redocly. As regras `no-empty-servers` e `security-defined` têm exceção porque os contratos existentes deixam esses metadados documentais implícitos. Erros nas demais regras continuam interrompendo a suíte.

Execute o comando abaixo a partir de `backend` para selecionar um grupo.

```powershell
php tests/executar_regressao.php --grupo=todos --junit=../outputs/testes/backend-regressao.xml
```

Os grupos disponíveis são `core`, `suite`, `cliente` e `todos`. O comando `php tests/executar_core.php` continua executando o core.
