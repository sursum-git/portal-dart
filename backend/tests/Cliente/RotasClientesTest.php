<?php

declare(strict_types=1);

require_once __DIR__ . '/apoio_persistencia_cliente.php';

return static function (SuiteCore $suite): void {
    $suite->adicionar('Roteador de Clientes distingue catálogo, recurso, método e caminho inexistente', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            $http = prepararControladorHttpCliente($banco, $ids);
            $correlacao = uuidPersistenciaCliente($banco);

            $catalogo = $http['controlador']->rotear(
                'GET',
                '/api/clientes/catalogos/situacoes',
                $http['cabecalhos'],
                ['unidadeId' => $ids['unidade']],
                [],
                $correlacao,
            );
            igual(200, $catalogo->status);
            igual($ids['situacao_ativa'], $catalogo->corpo['itens'][0]['id']);

            $metodo = $http['controlador']->rotear(
                'DELETE',
                '/api/clientes',
                $http['cabecalhos'],
                ['unidadeId' => $ids['unidade']],
                [],
                $correlacao,
            );
            igual(405, $metodo->status);

            $inexistente = $http['controlador']->rotear(
                'GET',
                '/api/clientes/nao-e-uuid/filhos',
                $http['cabecalhos'],
                ['unidadeId' => $ids['unidade']],
                [],
                $correlacao,
            );
            igual(404, $inexistente->status);
        });
    });

    $suite->adicionar('Front controller registra Clientes sem remover diagnóstico e tema', static function (): void {
        $fonte = file_get_contents(__DIR__ . '/../../public/index.php');
        verdadeiro(is_string($fonte));
        verdadeiro(str_contains($fonte, '/api/clientes'));
        verdadeiro(str_contains($fonte, '/api/diagnostico'));
        verdadeiro(str_contains($fonte, '/api/temas-visuais/'));
    });
};
