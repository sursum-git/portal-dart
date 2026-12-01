#Requires -Version 7.2
[CmdletBinding()]
param()

$ErrorActionPreference = 'Stop'
$PSNativeCommandUseErrorActionPreference = $false
$caracteresInvalidosXml = '[\x00-\x08\x0B\x0C\x0E-\x1F\uFFFE\uFFFF]'

function Executar-Comando {
    param([string]$Comando, [string[]]$Argumentos)

    & $Comando @Argumentos
    if ($LASTEXITCODE -ne 0) {
        throw "$Comando $($Argumentos -join ' ') terminou com código $LASTEXITCODE."
    }
}

function Gravar-JUnit {
    param([string]$Arquivo, [string]$Nome, [object[]]$Casos)

    $falhas = @($Casos | Where-Object { $_.Erros.Count -gt 0 })
    $ignorados = @($Casos | Where-Object { $_.Ignorado -and $_.Erros.Count -eq 0 })
    $configuracao = [System.Xml.XmlWriterSettings]::new()
    $configuracao.Indent = $true
    $configuracao.Encoding = [System.Text.UTF8Encoding]::new($false)
    $temporario = "$Arquivo.$([Guid]::NewGuid().ToString('N')).tmp"

    try {
        $xml = [System.Xml.XmlWriter]::Create($temporario, $configuracao)
        try {
            $xml.WriteStartDocument()
            $xml.WriteStartElement('testsuites')
            $xml.WriteStartElement('testsuite')
            $xml.WriteAttributeString('name', $Nome)
            $xml.WriteAttributeString('tests', [string]$Casos.Count)
            $xml.WriteAttributeString('failures', [string]$falhas.Count)
            $xml.WriteAttributeString('skipped', [string]$ignorados.Count)

            foreach ($caso in $Casos) {
                $xml.WriteStartElement('testcase')
                $xml.WriteAttributeString('name', ($caso.Nome -replace $caracteresInvalidosXml, '�'))
                $xml.WriteAttributeString('classname', $Nome)
                $segundos = $caso.Duracao / 1000
                $xml.WriteAttributeString('time', $segundos.ToString('0.000', [Globalization.CultureInfo]::InvariantCulture))
                if ($caso.Erros.Count -gt 0) {
                    $xml.WriteElementString('failure', (($caso.Erros -join "`n`n") -replace $caracteresInvalidosXml, '�'))
                }
                elseif ($caso.Ignorado) {
                    $xml.WriteStartElement('skipped')
                    $xml.WriteEndElement()
                }
                $xml.WriteEndElement()
            }

            $xml.WriteEndElement()
            $xml.WriteEndElement()
            $xml.WriteEndDocument()
        }
        finally {
            $xml.Dispose()
        }

        [System.IO.File]::Move($temporario, $Arquivo, $true)
    }
    finally {
        if (Test-Path -LiteralPath $temporario) {
            Remove-Item -LiteralPath $temporario
        }
    }
}

function Invocar-ComandoComSaida {
    param([string]$Comando, [string[]]$Argumentos)

    $fluxo = [System.Collections.Generic.List[string]]::new()
    $relogio = [System.Diagnostics.Stopwatch]::StartNew()
    try {
        & $Comando @Argumentos 2>&1 | ForEach-Object {
            $linha = [string]$_
            Write-Host $linha
            $fluxo.Add($linha)
        }
        $codigo = $LASTEXITCODE
    }
    catch {
        $codigo = 1
        $fluxo.Add($_.Exception.Message)
        Write-Host $_.Exception.Message
    }

    return [pscustomobject]@{
        Codigo = $codigo
        Saida = $fluxo.ToArray()
        Duracao = $relogio.ElapsedMilliseconds
    }
}

function Gravar-JUnitEtapa {
    param([string]$Arquivo, [string]$Nome, [long]$Duracao = 0, [string[]]$Erros = @())

    $caso = [pscustomobject]@{ Nome = $Nome; Duracao = $Duracao; Erros = $Erros; Ignorado = $false }
    Gravar-JUnit -Arquivo $Arquivo -Nome $Nome -Casos @($caso)
}

function Executar-ComandoComJUnit {
    param([string]$Comando, [string[]]$Argumentos, [string]$Arquivo, [string]$Nome)

    $resultado = Invocar-ComandoComSaida $Comando $Argumentos
    $erros = @()
    if ($resultado.Codigo -ne 0) {
        $mensagem = "$Nome terminou com código $($resultado.Codigo)."
        $erros = @($mensagem) + $resultado.Saida
    }

    Gravar-JUnitEtapa -Arquivo $Arquivo -Nome $Nome -Duracao $resultado.Duracao -Erros $erros
    if ($resultado.Codigo -ne 0) {
        throw $mensagem
    }
}

function Testar-PHPUnit {
    param([string[]]$ArgumentosDocker, [string]$PastaRelatorios)

    $arquivo = Join-Path $PastaRelatorios 'backend-phpunit.xml'
    $nomeTemporario = "backend-phpunit.$([Guid]::NewGuid().ToString('N')).tmp"
    $temporario = Join-Path $PastaRelatorios $nomeTemporario
    try {
        $resultado = Invocar-ComandoComSaida docker ($ArgumentosDocker + @('php', 'vendor/bin/phpunit', '--log-junit', "/projeto/outputs/testes/$nomeTemporario"))
        try {
            $junit = [System.Xml.XmlDocument]::new()
            $junit.PreserveWhitespace = $true
            $junit.Load($temporario)
            if ($junit.DocumentElement.Name -notin @('testsuites', 'testsuite') -or $junit.SelectNodes('//testsuite').Count -eq 0) {
                throw 'O XML do PHPUnit não contém uma suíte JUnit.'
            }
        }
        catch {
            $mensagem = "PHPUnit terminou com código $($resultado.Codigo) e não gerou um JUnit válido. $($_.Exception.Message)"
            Gravar-JUnitEtapa -Arquivo $arquivo -Nome 'PHPUnit' -Duracao $resultado.Duracao -Erros (@($mensagem) + $resultado.Saida)
            throw $mensagem
        }

        foreach ($erro in $junit.SelectNodes('//testcase/error')) {
            $falha = $junit.CreateElement('failure')
            foreach ($atributo in $erro.Attributes) {
                $null = $falha.Attributes.Append($atributo.CloneNode($true))
            }
            while ($erro.HasChildNodes) {
                $null = $falha.AppendChild($erro.FirstChild)
            }
            $null = $erro.ParentNode.ReplaceChild($falha, $erro)
        }

        if ($resultado.Codigo -ne 0 -and $junit.SelectNodes('//testcase/failure').Count -eq 0) {
            $suite = $junit.SelectSingleNode('//testsuite[not(testsuite)]')
            $caso = $junit.CreateElement('testcase')
            $caso.SetAttribute('name', 'Execução do PHPUnit')
            $caso.SetAttribute('classname', 'PHPUnit')
            $falha = $junit.CreateElement('failure')
            $mensagem = "PHPUnit terminou com código $($resultado.Codigo)."
            $falha.InnerText = ((@($mensagem) + $resultado.Saida) -join [Environment]::NewLine) -replace $caracteresInvalidosXml, '�'
            $null = $caso.AppendChild($falha)
            $null = $suite.AppendChild($caso)
        }

        foreach ($suite in $junit.SelectNodes('//testsuite | /testsuites[@tests or @failures or @errors]')) {
            $suite.SetAttribute('tests', [string]$suite.SelectNodes('.//testcase').Count)
            $suite.SetAttribute('failures', [string]$suite.SelectNodes('.//testcase[failure]').Count)
            $suite.SetAttribute('errors', '0')
        }
        $junit.Save($temporario)
        [System.IO.File]::Move($temporario, $arquivo, $true)

        if ($resultado.Codigo -ne 0 -or $junit.SelectNodes('//testcase/failure').Count -gt 0) {
            throw "PHPUnit terminou com código $($resultado.Codigo). Consulte $arquivo."
        }
    }
    finally {
        if (Test-Path -LiteralPath $temporario) {
            Remove-Item -LiteralPath $temporario
        }
    }
}

function Testar-Flutter {
    param([string]$Arquivo, [string]$Nome, [string[]]$Argumentos = @())

    $casos = [ordered]@{}
    $diagnosticos = [System.Collections.Generic.List[string]]::new()
    $sucesso = $null
    $saida = @(flutter test --machine @Argumentos)
    $codigo = $LASTEXITCODE

    foreach ($linha in $saida) {
        try {
            $evento = ConvertFrom-Json -InputObject $linha
        }
        catch {
            Write-Host $linha
            $diagnosticos.Add($linha)
            continue
        }

        switch ($evento.type) {
            'testStart' {
                $casos[[string]$evento.test.id] = [pscustomobject]@{
                    Nome = [string]$evento.test.name
                    Inicio = [double]$evento.time
                    Duracao = 0
                    Oculto = $true
                    Ignorado = $false
                    Erros = [System.Collections.Generic.List[string]]::new()
                }
            }
            'error' {
                $caso = $casos[[string]$evento.testID]
                $mensagem = "$($evento.error)`n$($evento.stackTrace)"
                Write-Host $mensagem
                if ($null -ne $caso) {
                    $caso.Erros.Add($mensagem)
                }
                else {
                    $diagnosticos.Add($mensagem)
                }
            }
            'testDone' {
                $caso = $casos[[string]$evento.testID]
                if ($null -ne $caso) {
                    $caso.Duracao = ([double]$evento.time - $caso.Inicio)
                    $caso.Oculto = $evento.hidden
                    $caso.Ignorado = $evento.skipped
                    if ($evento.result -ne 'success' -and $caso.Erros.Count -eq 0) {
                        $caso.Erros.Add("Resultado informado pelo Flutter: $($evento.result)")
                    }
                }
            }
            'done' {
                $sucesso = $evento.success
            }
        }
    }

    $visiveis = @($casos.Values | Where-Object { -not $_.Oculto -or $_.Erros.Count -gt 0 })
    $totalFalhas = @($visiveis | Where-Object { $_.Erros.Count -gt 0 }).Count
    $falhou = $codigo -ne 0 -or $sucesso -ne $true -or $totalFalhas -gt 0
    if ($falhou -and $totalFalhas -eq 0) {
        $visiveis += [pscustomobject]@{
            Nome = 'Execução do Flutter'
            Duracao = 0
            Ignorado = $false
            Erros = @("Flutter terminou com código $codigo sem confirmar sucesso.") + $diagnosticos.ToArray()
        }
    }

    Gravar-JUnit -Arquivo $Arquivo -Nome $Nome -Casos $visiveis
    if ($falhou) {
        throw "flutter test --machine falhou em $Nome (código $codigo). Consulte $Arquivo."
    }
}

$raizProjeto = Split-Path -Parent $PSScriptRoot
$relatorios = Join-Path $raizProjeto 'outputs/testes'
Push-Location $raizProjeto
try {
    New-Item -ItemType Directory -Path $relatorios -Force | Out-Null
    Get-ChildItem -LiteralPath $relatorios -File |
        Where-Object { $_.Name -in @('backend-regressao.xml', 'backend-phpunit.xml', 'contratos-openapi.xml') -or $_.Name -like 'flutter-*.xml' -or $_.Name -like 'analise-flutter-*.xml' } |
        Remove-Item

    $arquivoAmbiente = Join-Path $raizProjeto '.env'
    if (-not (Test-Path -LiteralPath $arquivoAmbiente)) {
        $segredo = [Convert]::ToHexString([System.Security.Cryptography.RandomNumberGenerator]::GetBytes(32))
        $senhaBanco = [Convert]::ToHexString([System.Security.Cryptography.RandomNumberGenerator]::GetBytes(32))
        $senhaValkey = [Convert]::ToHexString([System.Security.Cryptography.RandomNumberGenerator]::GetBytes(32))
        $conteudo = @"
AMBIENTE=local
APP_SECRET=$segredo
SENHA_BANCO=$senhaBanco
POSTGRES_PASSWORD=$senhaBanco
VALKEY_PASSWORD=$senhaValkey
"@
        [System.IO.File]::WriteAllText($arquivoAmbiente, $conteudo)
    }

    Executar-Comando docker @('compose', 'up', '--build', '-d')
    Executar-Comando docker @('compose', 'exec', '-T', 'backend', 'php', 'bin/migrar.php')

    # Os testes de arquitetura leem arquivos do monorepo fora de backend.
    $backend = @('compose', 'run', '--rm', '--no-deps', '-T', '--volume', "${raizProjeto}:/projeto", '--workdir', '/projeto/backend')
    if (-not $IsWindows) {
        $usuario = Executar-Comando id @('-u')
        $grupo = Executar-Comando id @('-g')
        $backend += @('--user', "${usuario}:$grupo", '--env', 'COMPOSER_HOME=/tmp/composer')
    }
    $backend += 'backend'
    if (-not (Test-Path -LiteralPath 'backend/vendor/autoload.php') -or -not (Test-Path -LiteralPath 'backend/vendor/bin/phpunit')) {
        Executar-Comando docker ($backend + @('composer', 'install', '--prefer-dist', '--no-interaction', '--no-progress'))
    }
    Executar-Comando docker ($backend + @('php', 'tests/executar_regressao.php', '--grupo=todos', '--junit=/projeto/outputs/testes/backend-regressao.xml'))
    Testar-PHPUnit -ArgumentosDocker $backend -PastaRelatorios $relatorios

    $projetos = Get-ChildItem -LiteralPath frontend -Recurse -File -Filter pubspec.yaml | Sort-Object FullName
    foreach ($manifesto in $projetos) {
        $projeto = $manifesto.Directory
        $caminho = [System.IO.Path]::GetRelativePath((Join-Path $raizProjeto 'frontend'), $projeto.FullName) -replace '\\', '/'
        $partes = $caminho -split '/' | ForEach-Object { [Uri]::EscapeDataString($_).Replace('-', '%2D') }
        $nomeArquivo = "flutter-$($partes -join '-').xml"

        Push-Location $projeto.FullName
        try {
            if ($caminho -in @('apps/administracao', 'packages/clientes', 'packages/sincronizacao_offline')) {
                Executar-Comando flutter @('pub', 'get', '--enforce-lockfile')
            }
            else {
                Executar-Comando flutter @('pub', 'get')
            }
            $arquivoAnalise = Join-Path $relatorios "analise-$nomeArquivo"
            Executar-ComandoComJUnit flutter @('analyze') -Arquivo $arquivoAnalise -Nome "Análise de frontend/$caminho"
            if (Test-Path -LiteralPath test -PathType Container) {
                Testar-Flutter -Arquivo (Join-Path $relatorios $nomeArquivo) -Nome "frontend/$caminho"
                if ($caminho -eq 'apps/administracao') {
                    Testar-Flutter -Arquivo (Join-Path $relatorios 'flutter-administracao-chrome.xml') -Nome 'IndexedDB no Chrome' -Argumentos @('--platform', 'chrome', 'test/base_local_navegador_test.dart')
                }
            }
        }
        finally {
            Pop-Location
        }
    }

    $arquivoLint = Join-Path $relatorios 'contratos-openapi.xml'
    $nomeLint = 'Lint OpenAPI'
    $contratos = if (Test-Path -LiteralPath contratos/openapi -PathType Container) {
        Get-ChildItem -LiteralPath contratos/openapi -Recurse -File |
            Where-Object Extension -in @('.yaml', '.yml') |
            Sort-Object FullName
    }
    if (-not $contratos) {
        $mensagem = 'Nenhum contrato YAML encontrado em contratos/openapi.'
        Gravar-JUnitEtapa -Arquivo $arquivoLint -Nome $nomeLint -Erros @($mensagem)
        throw $mensagem
    }
    $npx = if ($IsWindows) { 'npx.cmd' } else { 'npx' }
    $regrasDocumentais = @('--skip-rule=no-empty-servers', '--skip-rule=security-defined')
    Executar-ComandoComJUnit $npx (@('--yes', '@redocly/cli@latest', 'lint') + $contratos.FullName + $regrasDocumentais) -Arquivo $arquivoLint -Nome $nomeLint
}
finally {
    Pop-Location
}
