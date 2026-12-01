#Requires -Version 7.2
[CmdletBinding()]
param(
    [switch]$PularSuite
)

$ErrorActionPreference = 'Stop'
$PSNativeCommandUseErrorActionPreference = $false
$raizProjeto = Split-Path -Parent $PSScriptRoot
$relatorio = Join-Path $raizProjeto 'outputs/testes/cliente-bloco-a-smoke.xml'

function Exigir([bool]$Condicao, [string]$Mensagem) {
    if (-not $Condicao) {
        throw $Mensagem
    }
}

function Gravar-ResultadoSmoke([string[]]$Erros = @()) {
    $pasta = Split-Path -Parent $relatorio
    New-Item -ItemType Directory -Path $pasta -Force | Out-Null
    $temporario = "$relatorio.$([Guid]::NewGuid().ToString('N')).tmp"
    $configuracao = [System.Xml.XmlWriterSettings]::new()
    $configuracao.Indent = $true
    $configuracao.Encoding = [System.Text.UTF8Encoding]::new($false)

    try {
        $xml = [System.Xml.XmlWriter]::Create($temporario, $configuracao)
        try {
            $xml.WriteStartDocument()
            $xml.WriteStartElement('testsuites')
            $xml.WriteStartElement('testsuite')
            $xml.WriteAttributeString('name', 'Cliente Bloco A - smoke HTTP')
            $xml.WriteAttributeString('tests', '1')
            $xml.WriteAttributeString('failures', $(if ($Erros.Count -gt 0) { '1' } else { '0' }))
            $xml.WriteAttributeString('skipped', '0')
            $xml.WriteStartElement('testcase')
            $xml.WriteAttributeString('name', 'listar, criar, alterar e consultar Cliente autenticado')
            $xml.WriteAttributeString('classname', 'Cliente Bloco A - smoke HTTP')
            if ($Erros.Count -gt 0) {
                $xml.WriteElementString('failure', ($Erros -join [Environment]::NewLine))
            }
            $xml.WriteEndElement()
            $xml.WriteEndElement()
            $xml.WriteEndElement()
            $xml.WriteEndDocument()
        }
        finally {
            $xml.Dispose()
        }

        [System.IO.File]::Move($temporario, $relatorio, $true)
    }
    finally {
        if (Test-Path -LiteralPath $temporario) {
            Remove-Item -LiteralPath $temporario
        }
    }
}

function Executar-DockerCapturando([string[]]$Argumentos) {
    $saida = @(& docker @Argumentos)
    if ($LASTEXITCODE -ne 0) {
        throw "docker $($Argumentos -join ' ') terminou com código $LASTEXITCODE."
    }

    return ($saida -join [Environment]::NewLine)
}

Push-Location $raizProjeto
try {
    if (Test-Path -LiteralPath $relatorio) {
        Remove-Item -LiteralPath $relatorio
    }

    if (-not $PularSuite) {
        & (Join-Path $PSScriptRoot 'executar-suite-testes.ps1')
    }

    try {
        $diagnostico = Invoke-WebRequest -UseBasicParsing -Uri 'http://localhost:8080/api/diagnostico'
        Exigir ($diagnostico.StatusCode -eq 200) 'O diagnóstico não retornou HTTP 200.'
        Exigir (-not [string]::IsNullOrWhiteSpace([string]$diagnostico.Headers['X-Correlacao'])) 'O diagnóstico não retornou X-Correlacao.'

        $preparacaoJson = Executar-DockerCapturando @(
            'compose', 'exec', '-T', 'backend', 'php', 'bin/preparar-smoke-cliente.php'
        )
        $preparacao = $preparacaoJson | ConvertFrom-Json
        foreach ($campo in @('token', 'unidadeId', 'clienteId')) {
            Exigir (-not [string]::IsNullOrWhiteSpace([string]$preparacao.$campo)) "O preparo do smoke não retornou $campo."
        }

        $cabecalhos = @{
            Authorization = "Bearer $($preparacao.token)"
            'X-Unidade-Id' = [string]$preparacao.unidadeId
        }
        $consultaUnidade = [Uri]::EscapeDataString([string]$preparacao.unidadeId)
        $urlClientes = 'http://localhost:8080/api/clientes'
        $listaInicial = Invoke-WebRequest -UseBasicParsing -Uri "${urlClientes}?unidadeId=$consultaUnidade" -Headers $cabecalhos
        Exigir ($listaInicial.StatusCode -eq 200) 'A listagem autenticada de Clientes não retornou HTTP 200.'

        $corpo = @{
            id = [string]$preparacao.clienteId
            unidadeId = [string]$preparacao.unidadeId
            nomeAbreviado = 'Smoke Bloco A'
            razaoSocial = 'Smoke Bloco A Ltda'
        } | ConvertTo-Json
        $baseCriacao = $corpo.TrimEnd()
        $baseCriacao = $baseCriacao.Substring(0, $baseCriacao.Length - 1)
        $estrutura = ',"extensao":[{},[],{"campos":{"a":"1","b":1,"c":true,"d":null}}]}'
        $corpo = $baseCriacao + $estrutura
        $cabecalhos['Idempotency-Key'] = [Guid]::NewGuid().ToString()
        foreach ($numeroGrande in @('9223372036854775808', '9223372036854775809')) {
            $cargaNumerica = $baseCriacao + ',"extensao":' + $numeroGrande + '}'
            $imprecisa = Invoke-WebRequest -Uri $urlClientes -Method Post -Headers $cabecalhos -ContentType 'application/json' -Body $cargaNumerica -SkipHttpErrorCheck
            Exigir ($imprecisa.StatusCode -eq 422 -and ($imprecisa.Content | ConvertFrom-Json).codigo -eq 'numero_json_invalido') 'Inteiro fora da faixa foi aceito ou reservado.'
        }
        # A criação com o mesmo UUID e a mesma chave comprova que as rejeições não gravaram Cliente nem recibo.
        $criacao = Invoke-WebRequest -UseBasicParsing -Uri $urlClientes -Method Post -Headers $cabecalhos -ContentType 'application/json' -Body $corpo
        Exigir ($criacao.StatusCode -eq 201) 'A criação autenticada de Cliente não retornou HTTP 201.'
        Exigir (-not [string]::IsNullOrWhiteSpace([string]$criacao.Headers['X-Correlacao'])) 'A criação não retornou X-Correlacao.'
        $clienteCriado = $criacao.Content | ConvertFrom-Json
        Exigir ($clienteCriado.id -eq $preparacao.clienteId) 'A criação retornou outro identificador de Cliente.'
        Exigir ($clienteCriado.versao -eq 1) 'A criação não iniciou o Cliente na versão 1.'

        $outraOrdem = $baseCriacao + ',"extensao":[{},[],{"campos":{"d":null,"c":true,"b":1,"a":"1"}}]}'
        $reenvioCriacao = Invoke-WebRequest -Uri $urlClientes -Method Post -Headers $cabecalhos -ContentType 'application/json' -Body $outraOrdem
        Exigir ($reenvioCriacao.Content -ceq $criacao.Content) 'O replay do POST alterou o cadastro ao reordenar um objeto interno.'
        $formaDistinta = $baseCriacao + $estrutura.Replace('[{},[],', '[[],[],')
        $conflitoForma = Invoke-WebRequest -Uri $urlClientes -Method Post -Headers $cabecalhos -ContentType 'application/json' -Body $formaDistinta -SkipHttpErrorCheck
        Exigir ($conflitoForma.StatusCode -eq 409 -and ($conflitoForma.Content | ConvertFrom-Json).codigo -eq 'conflito_idempotencia') 'O recibo confundiu um objeto vazio com uma lista.'

        # Reconstitui o digest da R1 para a criação real. A R1 ordenava a raiz,
        # reduzia o primeiro {} a [] e preservava a ordem do objeto interno "campos".
        $arvore = $corpo | ConvertFrom-Json -AsHashtable
        $arvore.extensao[0] = @()
        $ordenadaR1 = [ordered]@{}
        foreach ($campo in ($arvore.Keys | Sort-Object -CaseSensitive)) {
            $ordenadaR1[$campo] = $arvore[$campo]
        }
        $jsonR1 = $ordenadaR1 | ConvertTo-Json -Compress -Depth 8
        $hashR1 = [Convert]::ToHexString([Security.Cryptography.SHA256]::HashData([Text.Encoding]::UTF8.GetBytes($jsonR1))).ToLowerInvariant()
        $chaveCriacao = $cabecalhos['Idempotency-Key']
        $sqlRecibo = @'
UPDATE idempotencia_http_cliente SET versao_hash = 1, hash_carga = :'hash'
WHERE (contratante_id, usuario_id, unidade_id, operacao, chave) =
      (:'contratante', :'usuario', :'unidade', 'POST /api/clientes', :'chave')
RETURNING chave;
'@
        $psql = 'exec psql -XAtq -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB" "$@"'
        $parametros = @('-v', "hash=$hashR1", '-v', "contratante=$($preparacao.contratanteId)",
            '-v', "usuario=$($preparacao.usuarioId)", '-v', "unidade=$($preparacao.unidadeId)", '-v', "chave=$chaveCriacao")
        $chaveAtualizada = $sqlRecibo | docker compose exec -T postgres sh -c $psql sh @parametros
        Exigir ($LASTEXITCODE -eq 0 -and $chaveAtualizada -ceq $chaveCriacao) 'O preparo do recibo R1 não encontrou a criação do smoke.'
        $reenvioLegado = Invoke-WebRequest -Uri $urlClientes -Method Post -Headers $cabecalhos -ContentType 'application/json' -Body $outraOrdem -SkipHttpErrorCheck
        Exigir ($reenvioLegado.StatusCode -eq 409 -and ($reenvioLegado.Content | ConvertFrom-Json).codigo -ceq 'legado_inconclusivo') 'O reenvio R1 com a ordem interna trocada deveria devolver 409 legado_inconclusivo.'

        $edicao = @{ unidadeId = [string]$preparacao.unidadeId; versao = 1; codigoErpPadrao = 'SMOKE-1' } | ConvertTo-Json
        $urlCliente = "${urlClientes}/$($preparacao.clienteId)"
        $cabecalhos['Idempotency-Key'] = [Guid]::NewGuid().ToString()
        $alteracao = Invoke-WebRequest -Uri $urlCliente -Method Patch -Headers $cabecalhos -ContentType 'application/json' -Body $edicao
        Exigir ($alteracao.StatusCode -eq 200) 'A alteração cadastral não retornou HTTP 200.'
        Exigir ([string]$alteracao.Headers['X-Versao'] -eq '2') 'A alteração não devolveu a versão 2.'
        $reenvio = Invoke-WebRequest -Uri $urlCliente -Method Patch -Headers $cabecalhos -ContentType 'application/json' -Body $edicao
        Exigir ($reenvio.Content -ceq $alteracao.Content) 'O reenvio de PATCH mudou a resposta.'
        Exigir ([string]$reenvio.Headers['X-Correlacao'] -eq [string]$alteracao.Headers['X-Correlacao']) 'O reenvio perdeu a correlação original.'
        $cabecalhos['Idempotency-Key'] = [Guid]::NewGuid().ToString()
        $repeticao = Invoke-WebRequest -Uri $urlCliente -Method Patch -Headers $cabecalhos -ContentType 'application/json' -Body $edicao -SkipHttpErrorCheck
        Exigir ($repeticao.StatusCode -eq 409) 'A versão vencida deveria retornar HTTP 409.'

        $consulta = Invoke-WebRequest -UseBasicParsing -Uri "${urlClientes}/$($preparacao.clienteId)?unidadeId=$consultaUnidade" -Headers $cabecalhos
        Exigir ($consulta.StatusCode -eq 200) 'A consulta autenticada do Cliente não retornou HTTP 200.'
        $clienteConsultado = $consulta.Content | ConvertFrom-Json
        Exigir ($clienteConsultado.id -eq $preparacao.clienteId) 'A consulta não devolveu o Cliente criado.'

        Exigir ($clienteConsultado.versao -eq 2 -and $clienteConsultado.codigoErpPadrao -eq 'SMOKE-1') 'A consulta não preservou a alteração cadastral.'

        $listaFinal = Invoke-WebRequest -UseBasicParsing -Uri "${urlClientes}?unidadeId=$consultaUnidade" -Headers $cabecalhos
        $clientes = ($listaFinal.Content | ConvertFrom-Json).itens
        Exigir (@($clientes | Where-Object { $_.id -eq $preparacao.clienteId }).Count -eq 1) 'A listagem final não contém exatamente uma vez o Cliente criado.'

        $invalida = Invoke-WebRequest -Uri $urlClientes -Method Post -Headers $cabecalhos -ContentType 'application/json' -Body '{' -SkipHttpErrorCheck
        $erro = $invalida.Content | ConvertFrom-Json
        Exigir ($invalida.StatusCode -eq 400 -and $erro.correlacao -and $erro.correlacao -eq [string]$invalida.Headers['X-Correlacao']) 'JSON malformado perdeu o código ou a correlação.'
        $temporario = Join-Path ([IO.Path]::GetTempPath()) ("contrato-clientes-" + [Guid]::NewGuid() + ".json")
        try {
            $npx = if ($IsWindows) { 'npx.cmd' } else { 'npx' }
            & $npx --yes '@redocly/cli@latest' bundle contratos/openapi/clientes.yaml --dereferenced -o $temporario
            Exigir ($LASTEXITCODE -eq 0) 'Não foi possível resolver o contrato de Clientes.'
            $contrato = Get-Content -Raw $temporario | ConvertFrom-Json -AsHashtable
            $esquemaConflito = $contrato.paths['/api/clientes'].post.responses['409'].content['application/json'].schema | ConvertTo-Json -Depth 90
            Exigir (Test-Json -Json $reenvioLegado.Content -Schema $esquemaConflito -ErrorAction SilentlyContinue) 'ErroConflito de POST /api/clientes rejeitou o corpo HTTP 409 legado_inconclusivo.'
            $erroDesconhecido = $reenvioLegado.Content | ConvertFrom-Json -AsHashtable
            $erroDesconhecido.codigo = 'codigo_nao_documentado'
            Exigir (-not (Test-Json -Json ($erroDesconhecido | ConvertTo-Json) -Schema $esquemaConflito -ErrorAction SilentlyContinue)) 'O esquema de 409 aceitou um código desconhecido.'
            $comum = @{ unidadeId = $preparacao.unidadeId; versao = 2 }
            $inicio = '2026-12-01T12:00:00Z'
            $uuid = [string]$preparacao.unidadeId
            $casosEntrada = @(
                @('documentos', 'patch', @{ valor = '123' }, $true),
                @('documentos', 'patch', @{ meio = 'email' }, $false),
                @('contatos', 'patch', @{ meio = 'email' }, $true),
                @('contatos', 'patch', @{ extra = 1 }, $false),
                @('enderecos', 'patch', @{ cidadeId = $uuid }, $true),
                @('enderecos', 'patch', @{ cidadeId = $uuid; estadoId = $null }, $false),
                @('enderecos', 'patch', @{ bairroId = $uuid; cidadeId = $null }, $false),
                @('enderecos', 'patch', @{ bairroId = $uuid; estadoId = $null }, $false),
                @('contatos', 'patch', @{ finalidades = @(@{ tipoContatoId = $uuid; princial = $true }) }, $false),
                @('enderecos', 'patch', @{ tipos = @(@{ tipoId = $uuid; padao = $true }) }, $false),
                @('contatos', 'post', @{ inicioEm = $inicio; meio = 'email'; valor = 'a@example.test'; finalidades = @(@{ tipoContatoId = $uuid; princial = $true }) }, $false),
                @('contatos', 'post', @{ inicioEm = $inicio; meio = 'email'; valor = 'a@example.test'; finalidades = @(@{ tipoContatoId = $uuid; principal = $true }) }, $true),
                @('enderecos', 'post', @{ inicioEm = $inicio; paisId = $uuid; logradouro = 'Rua'; semNumero = $true; tipos = @(@{ tipoId = $uuid; padao = $true }) }, $false),
                @('enderecos', 'post', @{ inicioEm = $inicio; paisId = $uuid; logradouro = 'Rua'; semNumero = $true; tipos = @(@{ tipoId = $uuid; padrao = $true }) }, $true),
                @('enderecos', 'patch', @{ semNumero = $true; numero = '7' }, $false),
                @('enderecos', 'patch', @{}, $false),
                @('documentos', 'post', @{ inicioEm = $inicio; valor = '123' }, $true),
                @('documentos', 'post', @{ valor = '123' }, $false),
                @('contatos', 'post', @{ inicioEm = $inicio; meio = 'email'; valor = 'a@example.test' }, $true),
                @('contatos', 'post', @{ inicioEm = $inicio; valor = 'a@example.test' }, $false),
                @('contatos', 'post', @{ inicioEm = $inicio; meio = 'email' }, $false),
                @('enderecos', 'post', @{ inicioEm = $inicio; paisId = $uuid; logradouro = 'Rua'; semNumero = $true }, $true),
                @('enderecos', 'post', @{ inicioEm = $inicio; paisId = $uuid; logradouro = 'Rua'; numero = '7'; cidadeId = $uuid }, $false),
                @('enderecos', 'post', @{ inicioEm = $inicio; paisId = $uuid; logradouro = 'Rua'; numero = '7'; bairroId = $uuid }, $false),
                @('enderecos', 'post', @{ inicioEm = $inicio; paisId = $uuid; logradouro = 'Rua'; numero = '7'; semNumero = $true }, $false)
            )
            foreach ($caso in $casosEntrada) {
                $colecao, $metodo, $campos, $esperado = $caso
                $rota = "/api/clientes/{id}/$colecao/{registroId}"
                if ($metodo -eq 'post') { $rota += '/substituicoes' }
                $esquema = $contrato.paths[$rota][$metodo].requestBody.content['application/json'].schema | ConvertTo-Json -Depth 90
                $instancia = ($comum + $campos) | ConvertTo-Json -Depth 8
                $valido = Test-Json -Json $instancia -Schema $esquema -ErrorAction SilentlyContinue
                Exigir ($valido -eq $esperado) "Esquema $metodo $rota divergiu para $instancia."
            }
            $cabecalhos['Idempotency-Key'] = [Guid]::NewGuid().ToString()
            $extremo = '{"unidadeId":"' + $uuid + '","versao":2,"latitude":1e309}'
            $coordenada = Invoke-WebRequest -Uri "$urlCliente/enderecos" -Method Post -Headers $cabecalhos -ContentType 'application/json' -Body $extremo -SkipHttpErrorCheck
            Exigir ($coordenada.StatusCode -in @(400, 422)) 'Coordenada não representável deve gerar erro de entrada.'
            $amostras = @(
                @('/api/clientes', 'get', '200', $listaFinal.Content),
                @('/api/clientes', 'post', '201', $criacao.Content),
                @('/api/clientes', 'post', '400', $invalida.Content),
                @('/api/clientes/{id}', 'patch', '409', $repeticao.Content)
            )
            $rotaContatos = "$urlCliente/contatos"
            $cabecalhos['Idempotency-Key'] = [Guid]::NewGuid().ToString()
            $dadosContato = @{ unidadeId = $preparacao.unidadeId; versao = 2; meio = 'email'; valor = 'smoke@example.test'; finalidades = @{} }
            $formaInvalida = Invoke-WebRequest -Uri $rotaContatos -Method Post -Headers $cabecalhos -ContentType 'application/json' -Body ($dadosContato | ConvertTo-Json) -SkipHttpErrorCheck
            Exigir ($formaInvalida.StatusCode -eq 422) 'O HTTP aceitou um objeto onde finalidades exige uma lista.'
            $dadosContato.finalidades = @()
            $comContato = Invoke-WebRequest -Uri $rotaContatos -Method Post -Headers $cabecalhos -ContentType 'application/json' -Body ($dadosContato | ConvertTo-Json)
            $amostras += ,@('/api/clientes/{id}/contatos', 'post', '201', $comContato.Content)
            $reenvioContato = Invoke-WebRequest -Uri $rotaContatos -Method Post -Headers $cabecalhos -ContentType 'application/json' -Body ($dadosContato | ConvertTo-Json)
            Exigir ($reenvioContato.Content -ceq $comContato.Content) 'O reenvio duplicou o contato.'
            foreach ($colecao in @('unidades', 'documentos', 'enderecos', 'contatos')) {
                $filhos = Invoke-WebRequest -Uri "$urlCliente/${colecao}?unidadeId=$consultaUnidade" -Headers $cabecalhos
                $amostras += ,@("/api/clientes/{id}/$colecao", 'get', '200', $filhos.Content)
            }
            $catalogo = Invoke-WebRequest -Uri "$urlClientes/catalogos/situacoes?unidadeId=$consultaUnidade" -Headers $cabecalhos
            $amostras += ,@('/api/clientes/catalogos/situacoes', 'get', '200', $catalogo.Content)
            foreach ($amostra in $amostras) {
                $rota, $metodo, $status, $instancia = $amostra
                $esquema = $contrato.paths[$rota][$metodo].responses[$status].content['application/json'].schema | ConvertTo-Json -Depth 90
                Exigir (Test-Json -Json $instancia -Schema $esquema) "Resposta fora do esquema de $metodo $rota $status."
            }
        } finally {
            Remove-Item $temporario -ErrorAction SilentlyContinue
        }

        Gravar-ResultadoSmoke
        Write-Host 'Bloco A de Cliente validado: suíte cumulativa e smoke HTTP autenticado aprovados.'
    }
    catch {
        Gravar-ResultadoSmoke -Erros @($_.Exception.Message, ($_ | Out-String))
        throw
    }
}
finally {
    Pop-Location
}
