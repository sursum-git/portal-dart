#Requires -Version 7.2
[CmdletBinding()]
param()

$ErrorActionPreference = 'Stop'
$repositorio = (Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$pastaTestes = Join-Path $repositorio '.superpowers'
$raiz = Join-Path $pastaTestes "fixture-suite-$([Guid]::NewGuid().ToString('N'))"

function Exigir([bool]$Condicao, [string]$Mensagem) {
    if (-not $Condicao) {
        throw $Mensagem
    }
}

function docker {
    $estado = $global:PortalSuiteTeste
    $global:LASTEXITCODE = 0
    $indice = [Array]::IndexOf($args, '--log-junit')
    if ($indice -lt 0) {
        return
    }

    $arquivo = Join-Path $estado.Relatorios ([IO.Path]::GetFileName($args[$indice + 1]))
    [IO.File]::WriteAllText($arquivo, '<testsuites><testsuite')
    $estado.RelatorioPrematuro = Test-Path -LiteralPath (Join-Path $estado.Relatorios 'backend-phpunit.xml')
    $estado.TemporarioEhXml = (Get-Item -LiteralPath $arquivo).Extension -eq '.xml'

    if ($estado.Cenario -eq 'phpunit-invalido') {
        Write-Error 'interrupção do PHPUnit antes de concluir o XML' -ErrorAction Continue
        $global:LASTEXITCODE = 17
        return
    }
    if ($estado.Cenario -eq 'phpunit-erro') {
        $conteudo = @'
<?xml version="1.0" encoding="UTF-8"?>
<testsuites tests="3" failures="1" errors="1">
  <testsuite name="backend" tests="3" failures="1" errors="1">
    <testsuite name="funcional" tests="1" failures="1" errors="0">
      <testcase name="asserção"><failure>falha anterior</failure></testcase>
    </testsuite>
    <testsuite name="infra" tests="2" failures="0" errors="1">
      <testcase name="exceção" file="teste.php"><error type="RuntimeException" message="ação &amp; erro"><![CDATA[Rastro <um> & dois]]></error></testcase>
      <testcase name="sucesso"/>
    </testsuite>
  </testsuite>
</testsuites>
'@
        $global:LASTEXITCODE = 2
    }
    else {
        $conteudo = '<testsuites><testsuite name="backend" tests="1" failures="0" errors="0"><testcase name="sucesso"/></testsuite></testsuites>'
    }
    [IO.File]::WriteAllText($arquivo, $conteudo)
    if ($estado.Cenario -eq 'phpunit-aviso') {
        Write-Output 'PHPUnit terminou com aviso do executor.'
        $global:LASTEXITCODE = 1
    }
}

function flutter {
    $estado = $global:PortalSuiteTeste
    $estado.FlutterExecutado = $true
    $global:LASTEXITCODE = 0
    if ($args[0] -eq 'analyze' -and $estado.Cenario -eq 'analise') {
        Write-Error 'análise & diagnóstico <erro>: lib/main.dart:1:1' -ErrorAction Continue
        $global:LASTEXITCODE = 5
    }
}

function npx {
    $estado = $global:PortalSuiteTeste
    $estado.LintExecutado = $true
    $global:LASTEXITCODE = 0
    if ($estado.Cenario -eq 'lint') {
        Write-Error 'contrato inválido & referência <ausente>' -ErrorAction Continue
        $global:LASTEXITCODE = 6
    }
}

Set-Alias -Name npx.cmd -Value npx -Scope Script

function Ler-Relatorio([string]$Pasta, [string]$Nome) {
    $arquivo = Join-Path $Pasta $Nome
    Exigir (Test-Path -LiteralPath $arquivo) "Relatório $Nome ausente."
    return [xml](Get-Content -LiteralPath $arquivo -Raw -Encoding utf8)
}

try {
    $falhas = [Collections.Generic.List[string]]::new()
    foreach ($modo in @('phpunit-atomico', 'phpunit-erro', 'phpunit-invalido', 'phpunit-aviso', 'analise', 'lint', 'sem-contratos')) {
        $pasta = Join-Path $raiz $modo
        foreach ($diretorio in @('scripts', 'frontend/apps/exemplo', 'contratos/openapi')) {
            New-Item -Path (Join-Path $pasta $diretorio) -ItemType Directory -Force | Out-Null
        }
        Set-Content -LiteralPath (Join-Path $pasta 'frontend/apps/exemplo/pubspec.yaml') -Value 'name: exemplo'
        if ($modo -ne 'sem-contratos') {
            Set-Content -LiteralPath (Join-Path $pasta 'contratos/openapi/exemplo.yml') -Value 'openapi: 3.1.0'
        }

        $scriptSuite = Join-Path $pasta 'scripts/executar-suite-testes.ps1'
        Copy-Item -LiteralPath (Join-Path $repositorio 'scripts/executar-suite-testes.ps1') -Destination $scriptSuite
        $global:PortalSuiteTeste = @{
            Cenario = $modo
            Relatorios = Join-Path $pasta 'outputs/testes'
            FlutterExecutado = $false
            LintExecutado = $false
        }
        $estado = $global:PortalSuiteTeste

        $erro = $null
        try { & $scriptSuite } catch { $erro = $_ }
        try {
            $phpunit = Ler-Relatorio $estado.Relatorios 'backend-phpunit.xml'
            switch ($modo) {
                'phpunit-atomico' {
                    Exigir ($null -eq $erro) "A suíte de sucesso falhou. $erro"
                    Exigir (-not $estado.RelatorioPrematuro) 'O XML final do PHPUnit apareceu durante a gravação.'
                    Exigir (-not $estado.TemporarioEhXml) 'O temporário do PHPUnit podia ser enviado como XML.'
                    $analise = Ler-Relatorio $estado.Relatorios 'analise-flutter-apps-exemplo.xml'
                    $lint = Ler-Relatorio $estado.Relatorios 'contratos-openapi.xml'
                    Exigir ($analise.SelectSingleNode('//testsuite').GetAttribute('failures') -eq '0') 'Análise verde não apareceu no JUnit.'
                    Exigir ($lint.SelectSingleNode('//testsuite').GetAttribute('failures') -eq '0') 'Lint verde não apareceu no JUnit.'
                }
                'phpunit-erro' {
                    Exigir ($null -ne $erro -and $erro.Exception.Message -match 'código 2') 'Código de falha do PHPUnit se perdeu.'
                    Exigir ($phpunit.SelectNodes('//error').Count -eq 0) 'O erro do PHPUnit não foi convertido para failure.'
                    $convertido = $phpunit.SelectSingleNode('//testcase[@name="exceção"]/failure')
                    Exigir ($convertido.GetAttribute('type') -eq 'RuntimeException') 'Tipo da exceção se perdeu.'
                    Exigir ($convertido.GetAttribute('message') -eq 'ação & erro') 'Mensagem da exceção se perdeu.'
                    Exigir ($convertido.InnerText -eq 'Rastro <um> & dois') 'Rastro da exceção se perdeu.'
                    foreach ($caminho in @('/testsuites', '//testsuite[@name="backend"]', '//testsuite[@name="infra"]')) {
                        $elemento = $phpunit.SelectSingleNode($caminho)
                        $total = if ($caminho.EndsWith('infra"]')) { '1' } else { '2' }
                        Exigir ($elemento.GetAttribute('failures') -eq $total -and $elemento.GetAttribute('errors') -eq '0') "Contagem incorreta em $caminho."
                    }
                    Exigir (-not $estado.FlutterExecutado) 'O Flutter rodou após a falha do PHPUnit.'
                }
                'phpunit-invalido' {
                    Exigir ($null -ne $erro) 'O PHPUnit interrompido passou.'
                    $diagnostico = $phpunit.SelectSingleNode('//testcase/failure').InnerText
                    Exigir ($diagnostico -match 'código 17' -and $diagnostico -match 'interrupção do PHPUnit') 'O XML substituto perdeu o diagnóstico do PHPUnit.'
                    Exigir (-not $estado.FlutterExecutado) 'O Flutter rodou após o XML incompleto.'
                }
                'phpunit-aviso' {
                    Exigir ($null -ne $erro) 'O aviso retornado como erro foi mascarado.'
                    Exigir ($null -ne $phpunit.SelectSingleNode('//testcase[@name="sucesso"]')) 'O caso bem-sucedido do PHPUnit se perdeu.'
                    Exigir ($phpunit.SelectNodes('//testcase').Count -eq 2) 'Faltou o caso de falha do executor.'
                    $diagnostico = $phpunit.SelectSingleNode('//testcase/failure').InnerText
                    Exigir ($diagnostico -match 'código 1' -and $diagnostico -match 'aviso do executor') 'O diagnóstico do código não zero se perdeu.'
                    Exigir (-not $estado.FlutterExecutado) 'O Flutter rodou após o erro do executor.'
                }
                'analise' {
                    $analise = Ler-Relatorio $estado.Relatorios 'analise-flutter-apps-exemplo.xml'
                    Exigir ($null -ne $erro -and $erro.Exception.Message -match 'código 5') 'Código do analisador se perdeu.'
                    $diagnostico = $analise.SelectSingleNode('//testcase/failure').InnerText
                    Exigir ($diagnostico -match 'análise & diagnóstico <erro>: lib/main.dart:1:1') 'Diagnóstico stderr do analisador se perdeu.'
                    Exigir (-not $estado.LintExecutado) 'O lint rodou após a falha da análise.'
                }
                { $_ -in @('lint', 'sem-contratos') } {
                    $lint = Ler-Relatorio $estado.Relatorios 'contratos-openapi.xml'
                    Exigir ($null -ne $erro) 'A falha OpenAPI foi mascarada.'
                    $diagnostico = $lint.SelectSingleNode('//testcase/failure').InnerText
                    if ($modo -eq 'lint') {
                        Exigir ($diagnostico -match 'contrato inválido & referência <ausente>' -and $diagnostico -match 'código 6') 'Diagnóstico do Redocly se perdeu.'
                    }
                    else {
                        Exigir ($diagnostico -match 'Nenhum contrato YAML') 'A ausência de contratos não ficou diagnosticada.'
                        Exigir (-not $estado.LintExecutado) 'O Redocly recebeu uma lista vazia.'
                    }
                }
            }
            Exigir (@(Get-ChildItem -LiteralPath $estado.Relatorios -File -Filter '*.tmp').Count -eq 0) 'Sobrou um arquivo temporário.'
            Write-Host "PASS: $modo"
        }
        catch {
            $falhas.Add("$modo — $($_.Exception.Message)")
        }
    }
    if ($falhas.Count -gt 0) {
        throw ($falhas -join [Environment]::NewLine)
    }
}
finally {
    Remove-Variable -Name PortalSuiteTeste -Scope Global -ErrorAction SilentlyContinue
    if (Test-Path -LiteralPath $raiz) {
        $resolvido = (Resolve-Path -LiteralPath $raiz).Path
        if ((Split-Path -Parent $resolvido) -eq (Resolve-Path -LiteralPath $pastaTestes).Path -and (Split-Path -Leaf $resolvido) -like 'fixture-suite-*') {
            Remove-Item -LiteralPath $resolvido -Recurse -Force
        }
    }
}
