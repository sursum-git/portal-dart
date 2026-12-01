[CmdletBinding()]
param(
    [string]$DiretorioDestino = (Join-Path $env:USERPROFILE 'develop'),
    [string]$Versao = '3.50.0'
)

$ErrorActionPreference = 'Stop'
$pastaFlutter = Join-Path $DiretorioDestino 'flutter'
$executavelFlutter = Join-Path $pastaFlutter 'bin\flutter.bat'

if (-not (Test-Path -LiteralPath $executavelFlutter)) {
    $nomeArquivoZip = "flutter_windows_$Versao-stable.zip"
    $arquivoZipDownloads = Join-Path (Join-Path $env:USERPROFILE 'Downloads') $nomeArquivoZip
    $arquivoZipTemporario = Join-Path $env:TEMP $nomeArquivoZip
    $arquivoZip = if (Test-Path -LiteralPath $arquivoZipDownloads) {
        $arquivoZipDownloads
    }
    else {
        $arquivoZipTemporario
    }
    $url = "https://storage.googleapis.com/flutter_infra_release/releases/stable/windows/flutter_windows_$Versao-stable.zip"

    New-Item -ItemType Directory -Force -Path $DiretorioDestino | Out-Null

    if (-not (Test-Path -LiteralPath $arquivoZip)) {
        Write-Host "Baixando Flutter $Versao (canal stable)..."
        Invoke-WebRequest -Uri $url -OutFile $arquivoZip
    }
    else {
        Write-Host "Usando ZIP já baixado: $arquivoZip"
    }

    Write-Host 'Extraindo SDK...'
    Expand-Archive -Path $arquivoZip -DestinationPath $DiretorioDestino -Force
}

$diretorioBin = Join-Path $pastaFlutter 'bin'
$pathUsuario = [Environment]::GetEnvironmentVariable('Path', 'User')
$itensPath = @($pathUsuario -split ';' | Where-Object { -not [string]::IsNullOrWhiteSpace($_) })

if ($itensPath -notcontains $diretorioBin) {
    [Environment]::SetEnvironmentVariable('Path', (($itensPath + $diretorioBin) -join ';'), 'User')
    Write-Host 'Flutter adicionado ao PATH do usuário. Abra um novo terminal após esta execução.'
}

& $executavelFlutter --version
& $executavelFlutter doctor
