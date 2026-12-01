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
                $http['cabecalhos'] + ['Idempotency-Key' => uuidPersistenciaCliente($banco)],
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
                $http['cabecalhos'] + ['Idempotency-Key' => uuidPersistenciaCliente($banco)],
                ['unidadeId' => $ids['unidade'], 'limite' => 1, 'deslocamento' => 0],
                [],
                uuidPersistenciaCliente($banco),
            );
            $segunda = $http['controlador']->rotear(
                'GET',
                '/api/clientes',
                $http['cabecalhos'] + ['Idempotency-Key' => uuidPersistenciaCliente($banco)],
                ['unidadeId' => $ids['unidade'], 'limite' => 1, 'deslocamento' => 1],
                [],
                uuidPersistenciaCliente($banco),
            );

            igual(200, $primeira->status);
            igual($clienteAlfa->id(), $primeira->corpo['itens'][0]['id']);
            igual($clienteBeta->id(), $segunda->corpo['itens'][0]['id']);
            igual('pendente', $primeira->corpo['itens'][0]['situacaoIntegracao']);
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
                $http['cabecalhos'] + ['Idempotency-Key' => uuidPersistenciaCliente($banco)],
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
                $http['cabecalhos'] + ['Idempotency-Key' => uuidPersistenciaCliente($banco)],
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
                $http['cabecalhos'] + ['Idempotency-Key' => uuidPersistenciaCliente($banco)],
                [],
                ['unidadeId' => $ids['unidade'], 'versao' => 1, 'codigoErpPadrao' => 'ERP-1'],
                $correlacao,
            );
            igual(200, $alterada->status);
            igual(2, $alterada->corpo['versao']);

            $conflito = $http['controlador']->rotear(
                'PATCH',
                '/api/clientes/' . $clienteId,
                $http['cabecalhos'] + ['Idempotency-Key' => uuidPersistenciaCliente($banco)],
                [],
                ['unidadeId' => $ids['unidade'], 'versao' => 1, 'codigoErpPadrao' => 'ERP-VELHO'],
                $correlacao,
            );
            igual(409, $conflito->status);
            igual('conflito_versao', $conflito->corpo['codigo']);
        });
    });

    $suite->adicionar('HTTP aplica a situação com sua permissão e mantém o PATCH misto atômico', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            [, $id] = cenarioServicoCliente($banco, $ids);
            $url = '/api/clientes/' . $id;
            $dados = ['versao' => 1, 'unidadeId' => $ids['unidade'], 'nomeAbreviado' => 'Filial',
                'situacaoPadraoId' => $ids['situacao_bloqueada']];
            $editor = prepararControladorHttpCliente($banco, $ids, ['alterar']);
            $gestor = prepararControladorHttpCliente($banco, $ids, ['alterar', 'alterar_situacao']);
            $enviar = fn (array $http, array $corpo) => $http['controlador']->rotear(
                'PATCH', $url, $http['cabecalhos'] + ['Idempotency-Key' => uuidPersistenciaCliente($banco)], [], $corpo, uuidPersistenciaCliente($banco),
            );
            igual(403, $enviar($editor, $dados)->status);
            igual(1, count(historicoPersistenciaCliente($banco, $id)));
            $salva = $enviar($gestor, $dados);
            igual(200, $salva->status);
            igual(2, $salva->corpo['versao']);
            igual($ids['situacao_bloqueada'], $salva->corpo['situacaoPadraoId']);
            igual('Filial', $salva->corpo['nomeAbreviado']);
            igual(2, count(historicoPersistenciaCliente($banco, $id)));
            igual(409, $enviar($gestor, $dados)->status);
        });
    });

    $suite->adicionar('HTTP habilita a unidade do vínculo e exige versão no catálogo', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            [, $id] = cenarioServicoCliente($banco, $ids);
            $http = prepararControladorHttpCliente($banco, $ids, ['alterar', 'manter_catalogo']);
            $enviar = fn (string $metodo, string $rota, array $dados) => $http['controlador']->rotear(
                $metodo, $rota, $http['cabecalhos'] + ['Idempotency-Key' => uuidPersistenciaCliente($banco), 'X-Unidade-Id' => $ids['unidade']], [], $dados + ['unidadeId' => $ids['unidade']],
                uuidPersistenciaCliente($banco),
            );
            $rota = '/api/clientes/' . $id . '/unidades';
            igual(403, $enviar('POST', $rota, ['versao' => 1, 'unidadeId' => $ids['outra_unidade']])->status);
            $ok = $enviar('POST', $rota, ['versao' => 1, 'unidadeId' => $ids['unidade'], 'codigoErpExcecao' => 'U-1']);
            igual(200, $ok->status);
            igual('U-1', $ok->corpo['unidades'][0]['codigoErpExcecao']);
            $catalogo = '/api/clientes/catalogos/tipos-contato/' . $ids['tipo_contato'];
            igual(422, $enviar('PUT', $catalogo, ['nome' => 'Cobrança'])->status);
            $salvo = $enviar('PUT', $catalogo, ['versao' => 0, 'nome' => 'Cobrança']);
            igual(200, $salvo->status);
            igual('1', $salvo->cabecalhos['X-Versao']);
            igual(409, $enviar('PUT', $catalogo, ['versao' => 0, 'nome' => 'Antigo'])->status);
        });
    });

    $suite->adicionar('HTTP corrige e substitui documento sem exigir consulta nem perder tipo e histórico', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            [, $id] = cenarioServicoCliente($banco, $ids);
            $http = prepararControladorHttpCliente($banco, $ids, ['alterar']);
            $rota = '/api/clientes/' . $id . '/documentos';
            $doc = uuidPersistenciaCliente($banco);
            $enviar = fn ($metodo, $url, $dados) => $http['controlador']->rotear($metodo, $url, $http['cabecalhos'] + ['Idempotency-Key' => uuidPersistenciaCliente($banco)],
                [], $dados + ['unidadeId' => $ids['unidade']], uuidPersistenciaCliente($banco));
            igual(201, $enviar('POST', $rota, ['versao' => 1, 'id' => $doc, 'tipoDocumentoId' => $ids['tipo_documento'],
                'valor' => '12345678000190', 'inicioEm' => '2026-01-01T00:00:00Z'])->status);
            igual(200, $enviar('PATCH', $rota . '/' . $doc, ['versao' => 2, 'valor' => '12345678000191'])->status);
            $nova = $enviar('POST', $rota . '/' . $doc . '/substituicoes', [
                'versao' => 3, 'valor' => '12345678000192', 'inicioEm' => '2026-02-01T00:00:00Z',
            ]);
            igual(201, $nova->status);
            igual(4, $nova->corpo['versao']);
            igual(2, count($nova->corpo['documentos']));
            igual(4, count(historicoPersistenciaCliente($banco, $id)));
        });
    });

    $suite->adicionar('HTTP seleciona principal e padrão por finalidade e respeita o instante da promoção', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            [, $id] = cenarioServicoCliente($banco, $ids);
            $http = prepararControladorHttpCliente($banco, $ids, ['alterar']);
            $rota = '/api/clientes/' . $id;
            $enviar = fn ($url, $dados) => $http['controlador']->rotear('POST', $rota . $url, $http['cabecalhos'] + ['Idempotency-Key' => uuidPersistenciaCliente($banco)],
                [], $dados + ['unidadeId' => $ids['unidade']], uuidPersistenciaCliente($banco));
            $contato = uuidPersistenciaCliente($banco);
            $inicio = '2026-01-01T00:00:00Z';
            igual(201, $enviar('/contatos', ['versao' => 1, 'id' => $contato, 'meio' => 'email', 'valor' => 'a@b.test',
                'inicioEm' => $inicio, 'finalidades' => [['tipoContatoId' => $ids['tipo_contato'], 'principal' => false]]])->status);
            $escolha = $enviar('/contatos/' . $contato . '/principal', ['versao' => 2, 'tipoId' => $ids['tipo_contato'],
                'momento' => '2027-01-01T00:00:00Z']);
            igual(200, $escolha->status);
            igual(false, $escolha->corpo['contatos'][0]['finalidades'][0]['principal']);
            $indevida = $http['controlador']->rotear('PATCH', $rota . '/contatos/' . $contato, $http['cabecalhos'] + ['Idempotency-Key' => uuidPersistenciaCliente($banco)], [], [
                'unidadeId' => $ids['unidade'], 'versao' => 3,
                'finalidades' => [['tipoContatoId' => $ids['tipo_contato'], 'principal' => true]],
            ], uuidPersistenciaCliente($banco));
            igual(422, $indevida->status);
            $endereco = uuidPersistenciaCliente($banco);
            $tipo = uuidPersistenciaCliente($banco);
            inserirPersistenciaCliente($banco, 'tipo_endereco', ['id' => $tipo, 'contratante_id' => $ids['contratante'],
                'codigo' => 'fiscal', 'nome' => 'Fiscal']);
            igual(201, $enviar('/enderecos', ['versao' => 3, 'id' => $endereco, 'paisId' => $ids['pais'],
                'inicioEm' => $inicio, 'logradouro' => 'Rua', 'numero' => '10', 'tipos' => [['tipoId' => $tipo, 'padrao' => false]]])->status);
            $escolha = $enviar('/enderecos/' . $endereco . '/padrao', ['versao' => 4, 'tipoId' => $tipo]);
            igual(200, $escolha->status);
            igual(true, $escolha->corpo['enderecos'][0]['tipos'][0]['padrao']);
            igual(5, $escolha->corpo['versao']);
        });
    });

    $suite->adicionar('PATCH completa os dados de um Cliente parcial antes de ativá-lo', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            $situacao = uuidPersistenciaCliente($banco);
            inserirPersistenciaCliente($banco, 'situacao_cliente', ['id' => $situacao, 'contratante_id' => $ids['contratante'],
                'codigo' => 'incompleto', 'nome' => 'Incompleto', 'comportamento' => 'incompleto']);
            $id = uuidPersistenciaCliente($banco);
            $parcial = Cliente::receberIncompleto($id, $ids['contratante'], $ids['unidade'],
                situacaoIncompleta: SituacaoCliente::criar($situacao, 'incompleto', 'incompleto'));
            (new RepositorioClientesPdo($banco))->salvar($parcial);
            $http = prepararControladorHttpCliente($banco, $ids, ['alterar', 'alterar_situacao']);
            $resposta = $http['controlador']->rotear('PATCH', '/api/clientes/' . $id, $http['cabecalhos'] + ['Idempotency-Key' => uuidPersistenciaCliente($banco)], [], [
                'versao' => 1, 'unidadeId' => $ids['unidade'], 'situacaoPadraoId' => $ids['situacao_ativa'],
                'nomeAbreviado' => 'Completo', 'razaoSocial' => 'Completo Ltda',
            ], uuidPersistenciaCliente($banco));
            igual(200, $resposta->status);
            igual($ids['situacao_ativa'], $resposta->corpo['situacaoPadraoId']);
            igual(2, $resposta->corpo['versao']);
            igual(1, count(historicoPersistenciaCliente($banco, $id)));
        });
    });
};
