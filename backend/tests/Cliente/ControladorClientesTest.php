<?php

declare(strict_types=1);

use Portal\Comercial\Cliente\Dominio\Cliente;
use Portal\Comercial\Cliente\Dominio\SituacaoCliente;
use Portal\Comercial\Cliente\Infraestrutura\RepositorioClientesPdo;

require_once __DIR__ . '/apoio_persistencia_cliente.php';

return static function (SuiteCore $suite): void {
    $suite->adicionar('API de Clientes exige Bearer válido e devolve X-Correlacao', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            $http = prepararControladorHttpCliente($banco, $ids);
            $correlacao = uuidPersistenciaCliente($banco);

            $resposta = $http['controlador']->rotear(
                'GET',
                '/api/clientes',
                [],
                ['unidadeId' => $ids['unidade']],
                [],
                $correlacao,
            );

            igual(401, $resposta->status);
            igual($correlacao, $resposta->cabecalhos['X-Correlacao']);
            igual('autenticacao_necessaria', $resposta->corpo['codigo']);
        });
    });

    $suite->adicionar('API de Clientes nega unidade fora do contexto', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            $http = prepararControladorHttpCliente($banco, $ids);

            $resposta = $http['controlador']->rotear(
                'GET',
                '/api/clientes',
                $http['cabecalhos'],
                ['unidadeId' => $ids['outra_unidade']],
                [],
                uuidPersistenciaCliente($banco),
            );

            igual(403, $resposta->status);
            igual('acesso_negado', $resposta->corpo['codigo']);
        });
    });

    $suite->adicionar('Listagem HTTP possui paginação estável e não vaza outro contratante', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco, 'HTTP-A');
            $outro = prepararPersistenciaCliente($banco, 'HTTP-B');
            $repositorio = new RepositorioClientesPdo($banco);
            $situacao = SituacaoCliente::criar($ids['situacao_ativa'], 'ativo', 'ativo');
            $clienteBeta = Cliente::criar(
                uuidPersistenciaCliente($banco),
                $ids['contratante'],
                $ids['unidade'],
                'Beta',
                'Beta Ltda',
                $situacao,
            );
            $clienteAlfa = Cliente::criar(
                uuidPersistenciaCliente($banco),
                $ids['contratante'],
                $ids['unidade'],
                'Alfa',
                'Alfa Ltda',
                $situacao,
            );
            $repositorio->salvar($clienteBeta);
            $repositorio->salvar($clienteAlfa);
            $repositorio->salvar(Cliente::criar(
                uuidPersistenciaCliente($banco),
                $outro['contratante'],
                $outro['unidade'],
                'Aardvark sigiloso',
                'Outro Contratante Ltda',
                SituacaoCliente::criar($outro['situacao_ativa'], 'ativo', 'ativo'),
            ));
            $http = prepararControladorHttpCliente($banco, $ids);

            $primeira = $http['controlador']->rotear(
                'GET',
                '/api/clientes',
                $http['cabecalhos'],
                ['unidadeId' => $ids['unidade'], 'limite' => 1, 'deslocamento' => 0],
                [],
                uuidPersistenciaCliente($banco),
            );
            $segunda = $http['controlador']->rotear(
                'GET',
                '/api/clientes',
                $http['cabecalhos'],
                ['unidadeId' => $ids['unidade'], 'limite' => 1, 'deslocamento' => 1],
                [],
                uuidPersistenciaCliente($banco),
            );

            igual(200, $primeira->status);
            igual($clienteAlfa->id(), $primeira->corpo['itens'][0]['id']);
            igual($clienteBeta->id(), $segunda->corpo['itens'][0]['id']);
            igual('sincronizado', $primeira->corpo['itens'][0]['situacaoIntegracao']);
            verdadeiro(!array_key_exists('contratanteId', $primeira->corpo['itens'][0]));
            verdadeiro(!str_contains(json_encode($primeira->corpo, JSON_THROW_ON_ERROR), $outro['contratante']));
        });
    });

    $suite->adicionar('API devolve 422 para cadastro incompleto e 409 para versão vencida', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            $http = prepararControladorHttpCliente($banco, $ids, ['criar', 'alterar', 'consultar']);
            $correlacao = uuidPersistenciaCliente($banco);
            $invalida = $http['controlador']->rotear(
                'POST',
                '/api/clientes',
                $http['cabecalhos'],
                [],
                [
                    'id' => uuidPersistenciaCliente($banco),
                    'unidadeId' => $ids['unidade'],
                    'nomeAbreviado' => ' ',
                    'razaoSocial' => 'Inválida Ltda',
                ],
                $correlacao,
            );
            igual(422, $invalida->status);

            $clienteId = uuidPersistenciaCliente($banco);
            $criada = $http['controlador']->rotear(
                'POST',
                '/api/clientes',
                $http['cabecalhos'],
                [],
                [
                    'id' => $clienteId,
                    'unidadeId' => $ids['unidade'],
                    'nomeAbreviado' => 'Concorrência',
                    'razaoSocial' => 'Concorrência Ltda',
                ],
                $correlacao,
            );
            igual(201, $criada->status);
            igual(1, $criada->corpo['versao']);
            igual('1', $criada->cabecalhos['X-Versao']);

            $alterada = $http['controlador']->rotear(
                'PATCH',
                '/api/clientes/' . $clienteId,
                $http['cabecalhos'],
                [],
                ['unidadeId' => $ids['unidade'], 'versao' => 1, 'codigoErpPadrao' => 'ERP-1'],
                $correlacao,
            );
            igual(200, $alterada->status);
            igual(2, $alterada->corpo['versao']);

            $conflito = $http['controlador']->rotear(
                'PATCH',
                '/api/clientes/' . $clienteId,
                $http['cabecalhos'],
                [],
                ['unidadeId' => $ids['unidade'], 'versao' => 1, 'codigoErpPadrao' => 'ERP-VELHO'],
                $correlacao,
            );
            igual(409, $conflito->status);
            igual('conflito_versao', $conflito->corpo['codigo']);
        });
    });
};
