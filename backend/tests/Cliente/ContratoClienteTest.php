<?php

declare(strict_types=1);

/** @return array<string, string> */
function lerSecoesContratoCliente(string $yaml, int $recuo): array
{
    // O contrato segue o formato de mapas em bloco dos demais OpenAPI do projeto.
    preg_match_all('/^ {' . $recuo . '}([^ \t#:\r\n][^:\r\n]*):[^\r\n]*\R/m', $yaml, $linhas, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    $secoes = [];
    foreach ($linhas as $indice => [$linha, $chave]) {
        $inicio = $linha[1] + strlen($linha[0]);
        $fim = $linhas[$indice + 1][0][1] ?? strlen($yaml);
        $secoes[trim($chave[0], " \t'\"")] = substr($yaml, $inicio, $fim - $inicio);
    }

    return $secoes;
}

return static function (SuiteCore $suite): void {
    $suite->adicionar('Contrato OpenAPI define operações, respostas e esquemas de Cliente', static function (): void {
        $arquivo = dirname(__DIR__, 3) . '/contratos/openapi/clientes.yaml';
        verdadeiro(is_file($arquivo), 'O contrato clientes.yaml ainda não existe.');

        $raiz = lerSecoesContratoCliente((string) file_get_contents($arquivo), 0);
        $rotas = lerSecoesContratoCliente($raiz['paths'] ?? '', 2);
        $autorizacao = [401, 403];
        $leituraCliente = [200, 400, 401, 403, 404];
        $escritaCliente = [400, 401, 403, 404, 409];
        $esperadas = [
            '/api/clientes' => ['get' => [200, 400, ...$autorizacao], 'post' => [201, 400, ...$autorizacao]],
            '/api/clientes/{id}' => ['get' => $leituraCliente, 'patch' => [200, ...$escritaCliente]],
            '/api/clientes/{id}/unidades' => ['get' => $leituraCliente],
        ];
        foreach (['documentos', 'enderecos', 'contatos'] as $recurso) {
            $criacao = [201, 400, ...$autorizacao, 404];
            if ($recurso === 'documentos') {
                $criacao[] = 409;
            }
            $esperadas["/api/clientes/{id}/{$recurso}"] = ['get' => $leituraCliente, 'post' => $criacao];
        }
        foreach (['situacoes', 'tipos-documento', 'paises', 'estados', 'cidades', 'bairros', 'tipos-endereco', 'tipos-contato', 'aplicativos-comunicacao'] as $catalogo) {
            $esperadas["/api/clientes/catalogos/{$catalogo}"] = ['get' => [200, ...$autorizacao]];
        }

        foreach ($esperadas as $rota => $operacoes) {
            verdadeiro(isset($rotas[$rota]), "Rota ausente: {$rota}");
            $metodos = lerSecoesContratoCliente($rotas[$rota], 4);
            foreach ($operacoes as $metodo => $codigos) {
                verdadeiro(isset($metodos[$metodo]), "Operação ausente: {$metodo} {$rota}");
                $detalhes = lerSecoesContratoCliente($metodos[$metodo], 6);
                $respostas = lerSecoesContratoCliente($detalhes['responses'] ?? '', 8);
                foreach ($codigos as $codigo) {
                    verdadeiro(isset($respostas[$codigo]), "Resposta {$codigo} ausente: {$metodo} {$rota}");
                }
            }
        }

        foreach ($rotas as $caminho => $conteudo) {
            foreach (lerSecoesContratoCliente($conteudo, 4) as $metodo => $operacao) {
                if ($metodo === 'parameters') { continue; }
                $partes = lerSecoesContratoCliente($operacao, 6);
                $parametro = $metodo === 'get' ? 'UnidadeIdConsulta' : 'ChaveIdempotencia';
                verdadeiro(str_contains($partes['parameters'] ?? '', $parametro), "$metodo $caminho exige $parametro.");
                $respostas = lerSecoesContratoCliente($partes['responses'], 8);
                foreach (($metodo === 'get' ? [422, 500, 503] : [409, 422, 500, 503]) as $status) {
                    verdadeiro(isset($respostas[$status]), "Resposta $status ausente de $metodo $caminho.");
                }
            }
        }
        foreach (['documentos', 'enderecos', 'contatos'] as $colecao) {
            $metodos = lerSecoesContratoCliente($rotas["/api/clientes/{id}/$colecao"], 4);
            verdadeiro(str_contains($metodos['post'], "schema: {\$ref: '#/components/schemas/Cliente'}"));
        }
        foreach (['documentos', 'enderecos', 'contatos'] as $colecao) {
            foreach (['patch' => '', 'post' => '/substituicoes'] as $metodo => $sufixo) {
                $caminho = "/api/clientes/{id}/$colecao/{registroId}$sufixo";
                verdadeiro(isset($rotas[$caminho]), "Contrato específico ausente: $metodo $caminho");
            }
        }
        $componentes = lerSecoesContratoCliente($raiz['components'] ?? '', 2);
        $esquemas = lerSecoesContratoCliente($componentes['schemas'] ?? '', 4);
        foreach ([
            'Cliente' => ['id', 'nomeAbreviado', 'razaoSocial', 'codigoErpPadrao', 'situacaoPadraoId', 'versao'],
            'CriacaoCliente' => ['nomeAbreviado', 'razaoSocial', 'unidadeId'],
            'Erro' => ['codigo', 'mensagem'],
        ] as $nome => $campos) {
            verdadeiro(isset($esquemas[$nome]), "Esquema ausente: {$nome}");
            $detalhes = lerSecoesContratoCliente($esquemas[$nome], 6);
            $propriedades = lerSecoesContratoCliente($detalhes['properties'] ?? '', 8);
            foreach ($campos as $campo) {
                verdadeiro(isset($propriedades[$campo]), "Propriedade {$campo} ausente no esquema {$nome}");
            }
        }
    });
};
