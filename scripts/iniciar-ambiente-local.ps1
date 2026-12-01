[CmdletBinding()]
param()

$ErrorActionPreference = 'Stop'

function Nova-ChaveLocal {
    $bytes = New-Object byte[] 32
    $gerador = [System.Security.Cryptography.RandomNumberGenerator]::Create()

    try {
        $gerador.GetBytes($bytes)
    }
    finally {
        $gerador.Dispose()
    }

    return ([System.BitConverter]::ToString($bytes)).Replace('-', '').ToLowerInvariant()
}

$raizProjeto = Split-Path -Parent $PSScriptRoot
$arquivoAmbiente = Join-Path $raizProjeto '.env'

if (-not (Test-Path -LiteralPath $arquivoAmbiente)) {
    $segredoAplicacao = Nova-ChaveLocal
    $senhaBanco = Nova-ChaveLocal
    $conteudo = @"
AMBIENTE=local
APP_SECRET=$segredoAplicacao
SENHA_BANCO=$senhaBanco
POSTGRES_DB=portal
POSTGRES_USER=portal
POSTGRES_PASSWORD=$senhaBanco
VALKEY_PASSWORD=$senhaBanco
"@

    [System.IO.File]::WriteAllText($arquivoAmbiente, $conteudo, [System.Text.UTF8Encoding]::new($false))
    Write-Host 'Arquivo .env local criado com credenciais aleatórias.'
}

Push-Location $raizProjeto

try {
    docker compose up --build -d

    if ($LASTEXITCODE -ne 0) {
        throw 'A subida do Docker Compose falhou. Corrija o erro exibido antes de continuar.'
    }

    docker compose exec -T backend php bin/migrar.php

    if ($LASTEXITCODE -ne 0) {
        throw 'A aplicação das migrações falhou. Corrija o erro exibido antes de continuar.'
    }

    docker compose exec -T backend php tests/executar_core.php

    if ($LASTEXITCODE -ne 0) {
        throw 'Os testes tecnicos do core falharam. Corrija o erro exibido antes de continuar.'
    }

    $resposta = Invoke-WebRequest -UseBasicParsing -Uri 'http://localhost:8080/api/diagnostico'

    if ($resposta.StatusCode -ne 200 -or [string]::IsNullOrWhiteSpace($resposta.Headers['X-Correlacao'])) {
        throw 'O diagnóstico não retornou HTTP 200 e X-Correlacao.'
    }

    Write-Host 'Ambiente iniciado e diagnóstico validado.'
    Write-Output $resposta.Content
    $respostaCore = Invoke-WebRequest -UseBasicParsing -Uri 'http://localhost:8080/api/core/capacidades'
    $capacidades = $respostaCore.Content | ConvertFrom-Json

    if ($respostaCore.StatusCode -ne 200 -or $capacidades.fases.Count -ne 8) {
        throw 'O diagnostico das capacidades do core nao confirmou as Fases 0 a 7.'
    }

    foreach ($fase in $capacidades.fases) {
        if ($fase.situacaoTecnica -ne 'pronta_tecnicamente') {
            throw "A Fase $($fase.numero) ainda nao esta tecnicamente pronta."
        }
    }

    Write-Output $respostaCore.Content
}
finally {
    Pop-Location
}
