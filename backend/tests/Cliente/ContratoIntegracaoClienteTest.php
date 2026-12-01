<?php

declare(strict_types=1);

/** @return array<string, string> */
function lerSecoesContratoIntegracaoCliente(string $yaml, int $recuo): array
{
    preg_match_all('/^ {' . $recuo . '}([^ \\t#:\\r\\n][^:\\r\\n]*):[^\\r\\n]*\\R/m', $yaml, $linhas, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    $secoes = [];
    foreach ($linhas as $indice => [$linha, $chave]) {
        $inicio = $linha[1] + strlen($linha[0]);
        $fim = $linhas[$indice + 1][0][1] ?? strlen($yaml);
        $secoes[trim($chave[0], " \\t'\\\"")] = substr($yaml, $inicio, $fim - $inicio);
    }

    return $secoes;
}

return static function (SuiteCore $suite): void {
    $suite->adicionar('Contrato OpenAPI define entrada ERP, acompanhamento e resolução de conflitos', static function (): void {
        $arquivo = dirname(__DIR__, 3) . '/contratos/openapi/integracao-clientes.yaml';
        verdadeiro(is_file($arquivo), 'O contrato integracao-clientes.yaml ainda não existe.');
        $yaml = (string) file_get_contents($arquivo);
        $raiz = lerSecoesContratoIntegracaoCliente($yaml, 0);
        $rotas = lerSecoesContratoIntegracaoCliente($raiz['paths'] ?? '', 2);
        $esperadas = [
            '/api/integracoes/erp/clientes' => ['post' => [202, 400, 401, 403, 409, 422]],
            '/api/clientes/{id}/integracoes' => ['get' => [200, 401, 403, 404]],
            '/api/conflitos-sincronizacao-clientes' => ['get' => [200, 400, 401, 403]],
            '/api/conflitos-sincronizacao-clientes/{id}/resolucao' => ['post' => [200, 400, 401, 403, 404, 409, 422]],
        ];

        foreach ($esperadas as $rota => $operacoes) {
            verdadeiro(isset($rotas[$rota]), "Rota ausente: {$rota}");
            $metodos = lerSecoesContratoIntegracaoCliente($rotas[$rota], 4);
            foreach ($operacoes as $metodo => $codigos) {
                verdadeiro(isset($metodos[$metodo]), "Operação ausente: {$metodo} {$rota}");
                $detalhes = lerSecoesContratoIntegracaoCliente($metodos[$metodo], 6);
                $respostas = lerSecoesContratoIntegracaoCliente($detalhes['responses'] ?? '', 8);
                foreach ($codigos as $codigo) {
                    verdadeiro(isset($respostas[(string) $codigo]), "Resposta {$codigo} ausente em {$metodo} {$rota}");
                }
            }
        }

        foreach (['Idempotencia', 'Correlacao'] as $parametro) {
            verdadeiro(str_contains($yaml, $parametro . ':'), "Parâmetro {$parametro} ausente.");
        }
        verdadeiro(str_contains($yaml, 'name: Idempotency-Key'));
        verdadeiro(str_contains($yaml, 'name: X-Correlacao'));
        verdadeiro(str_contains($yaml, 'bearerFormat: JWT'));
        verdadeiro(str_contains($yaml, 'enum: [portal, erp, informado]'));
        verdadeiro(str_contains($yaml, 'enum: [aplicado, repetido, conflito, vinculo_manual, rejeitado]'));
    });
};
