<?php

declare(strict_types=1);

require_once __DIR__ . '/apoio_persistencia_cliente.php';

function chamarApiRevisao(PDO $banco, array $http, string $metodo, string $rota, array $dados,
    array $cabecalhos = [], ?string $correlacao = null): \Portal\Comercial\Cliente\Aplicacao\RespostaCliente
{
    return $http['controlador']->rotear($metodo, '/api/clientes' . $rota,
        $cabecalhos + $http['cabecalhos'], $metodo === 'GET' ? $dados : [], $metodo === 'GET' ? [] : $dados,
        $correlacao ?? uuidPersistenciaCliente($banco));
}

function executarFrontCliente(string $rota, array $ambiente): array
{
    $codigo = '$_SERVER["REQUEST_URI"] = $argv[1]; $_SERVER["REQUEST_METHOD"] = "GET";
        ob_start(); require $argv[2]; $corpo = ob_get_clean();
        echo json_encode([http_response_code(), json_decode($corpo, true)]);';
    $processo = proc_open([PHP_BINARY, '-r', $codigo, $rota, __DIR__ . '/../../public/index.php'],
        [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'a']], $canais, null, $ambiente + getenv());
    $saida = stream_get_contents($canais[1]);
    fclose($canais[1]);
    igual(0, proc_close($processo), 'O front controller encerrou sem emitir resposta.');
    return json_decode($saida, true, flags: JSON_THROW_ON_ERROR);
}

return static function (SuiteCore $suite): void {
    foreach (['ausente' => '', 'curto' => 'curto'] as $caso => $segredo) {
        $suite->adicionar("HTTP falha fechado com segredo {$caso}", static function () use ($segredo): void {
            [$status, $corpo] = executarFrontCliente('/api/clientes', ['APP_SECRET' => $segredo]);
            igual(503, $status);
            verdadeiro(is_string($corpo['correlacao'] ?? null));
        });
    }
    $suite->adicionar('Prefixo vizinho não entra no módulo de Clientes', static function (): void {
        [$status] = executarFrontCliente('/api/clientes-antigos', ['APP_SECRET' => '']);
        igual(404, $status);
    });
    $suite->adicionar('Falha de conexão gera resposta de infraestrutura com correlação', static function (): void {
        [$status, $corpo] = executarFrontCliente('/api/clientes', ['BANCO_PORTA' => '1']);
        verdadeiro(in_array($status, [500, 503], true));
        verdadeiro(is_string($corpo['correlacao'] ?? null));
    });

    $suite->adicionar('Reenvio após perda de ACK recupera POST e PATCH em outra conexão', static function (): void {
        testarClienteEmDuasConexoes(static function (PDO $banco, PDO $outra, array $ids): void {
            $http = prepararControladorHttpCliente($banco, $ids, ['criar', 'alterar']);
            $reaberto = prepararControladorHttpCliente($outra, $ids, ['criar', 'alterar']);
            $chave = ['Idempotency-Key' => uuidPersistenciaCliente($banco)];
            $dados = ['unidadeId' => $ids['unidade'], 'nomeAbreviado' => 'Portal', 'razaoSocial' => 'Portal Ltda'];
            $criada = chamarApiRevisao($banco, $http, 'POST', '', $dados, $chave);
            igual(201, $criada->status);
            $reenvio = chamarApiRevisao($outra, $reaberto, 'POST', '', array_reverse($dados, true), $chave);
            igual($criada->corpo, $reenvio->corpo);
            igual($criada->cabecalhos, $reenvio->cabecalhos);
            igual(201, $reenvio->status);
            $rota = '/' . $criada->corpo['id'];
            $edicao = ['unidadeId' => $ids['unidade'], 'versao' => 1, 'codigoErpPadrao' => 'A'];
            $alterada = chamarApiRevisao($banco, $http, 'PATCH', $rota, $edicao, $chave);
            igual(200, $alterada->status);
            $reenvio = chamarApiRevisao($outra, $reaberto, 'PATCH', $rota, $edicao, $chave);
            igual($alterada->cabecalhos, $reenvio->cabecalhos);
            igual($alterada->corpo, $reenvio->corpo);
            igual(200, $reenvio->status);
            $distinta = chamarApiRevisao($outra, $reaberto, 'PATCH', $rota,
                ['codigoErpPadrao' => 'B'] + $edicao, $chave);
            igual(409, $distinta->status);
            igual('conflito_idempotencia', $distinta->corpo['codigo']);
            $concorrente = chamarApiRevisao($outra, $reaberto, 'PATCH', $rota, $edicao,
                ['Idempotency-Key' => uuidPersistenciaCliente($outra)]);
            igual(409, $concorrente->status);
            igual('conflito_versao', $concorrente->corpo['codigo']);
            igual(2, count(historicoPersistenciaCliente($banco, $criada->corpo['id'])));
        });
    });

    $suite->adicionar('Repetição confere permissão atual antes de devolver o cadastro', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            $chave = ['Idempotency-Key' => uuidPersistenciaCliente($banco)];
            $dados = ['unidadeId' => $ids['unidade'], 'nomeAbreviado' => 'A', 'razaoSocial' => 'A Ltda'];
            $editor = prepararControladorHttpCliente($banco, $ids, ['criar']);
            igual(201, chamarApiRevisao($banco, $editor, 'POST', '', $dados, $chave)->status);
            $leitor = prepararControladorHttpCliente($banco, $ids);
            igual(403, chamarApiRevisao($banco, $leitor, 'POST', '', $dados, $chave)->status);
            $outro = prepararPersistenciaCliente($banco, 'Outro');
            $editor = prepararControladorHttpCliente($banco, $outro, ['criar']);
            $criada = chamarApiRevisao($banco, $editor, 'POST', '', ['unidadeId' => $outro['unidade']] + $dados, $chave);
            igual(201, $criada->status);
            igual([$outro['unidade']], array_column($criada->corpo['unidades'], 'unidadeId'));
        });
    });

    $suite->adicionar('Chave de operação e unidade no corpo são obrigatórias mesmo com cabeçalho de unidade', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            [, $id] = cenarioServicoCliente($banco, $ids);
            $http = prepararControladorHttpCliente($banco, $ids, ['consultar', 'alterar']);
            $chave = ['Idempotency-Key' => uuidPersistenciaCliente($banco), 'X-Unidade-Id' => $ids['unidade']];
            igual(422, chamarApiRevisao($banco, $http, 'GET', '/' . $id, [], $chave)->status);
            $dados = ['versao' => 1, 'codigoErpPadrao' => 'teste'];
            igual(422, chamarApiRevisao($banco, $http, 'PATCH', '/' . $id, $dados, $chave)->status);
            igual(422, chamarApiRevisao($banco, $http, 'PATCH', '/' . $id, $dados + ['unidadeId' => $ids['unidade']])->status);
            igual(1, count(historicoPersistenciaCliente($banco, $id)));
        });
    });

    $suite->adicionar('Somente a unidade selecionada aparece no mestre, vínculo e resposta de escrita', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            [, $id] = cenarioServicoCliente($banco, $ids);
            inserirPersistenciaCliente($banco, 'cliente_unidade', ['contratante_id' => $ids['contratante'],
                'cliente_id' => $id, 'unidade_id' => $ids['outra_unidade'], 'codigo_erp_excecao' => 'FILIAL-RESERVADA']);
            $http = prepararControladorHttpCliente($banco, $ids, ['consultar', 'alterar']);
            $unidade = ['unidadeId' => $ids['unidade']];
            foreach (['', '/' . $id, '/' . $id . '/unidades'] as $rota) {
                $leitura = chamarApiRevisao($banco, $http, 'GET', $rota, $unidade);
                igual(200, $leitura->status);
                verdadeiro(!str_contains(json_encode($leitura->corpo), 'FILIAL-RESERVADA'), $rota);
            }
            $mudanca = chamarApiRevisao($banco, $http, 'PATCH', '/' . $id, $unidade + ['versao' => 1, 'codigoErpPadrao' => 'a'],
                ['Idempotency-Key' => uuidPersistenciaCliente($banco)]);
            igual(200, $mudanca->status);
            igual([$ids['unidade']], array_column($mudanca->corpo['unidades'], 'unidadeId'));
        });
    });
    $suite->adicionar('Filtro de situação respeita exceção e pesquisa mestre sem vínculo', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            [, $id] = cenarioServicoCliente($banco, $ids);
            $banco->prepare('UPDATE cliente_unidade SET situacao_excecao_id = ? WHERE cliente_id = ?')->execute([$ids['situacao_bloqueada'], $id]);
            $http = prepararControladorHttpCliente($banco, $ids);
            $listar = fn ($situacao) => chamarApiRevisao($banco, $http, 'GET', '', ['unidadeId' => $ids['unidade'], 'situacaoId' => $situacao])->corpo['itens'];
            igual([$id], array_column($listar($ids['situacao_bloqueada']), 'id'));
            igual([], $listar($ids['situacao_ativa']));
            $banco->prepare('DELETE FROM cliente_unidade WHERE cliente_id = ?')->execute([$id]);
            igual([$id], array_column($listar($ids['situacao_ativa']), 'id'));
        });
    });
    $suite->adicionar('Consulta e histórico ocultam a existência de Cliente de outro contratante', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            $outro = prepararPersistenciaCliente($banco, 'Outro');
            [, $alheio] = cenarioServicoCliente($banco, $outro);
            $http = prepararControladorHttpCliente($banco, $ids, ['consultar', 'consultar_historico']);
            $correlacao = uuidPersistenciaCliente($banco);
            foreach (['', '/historico', '/unidades'] as $sufixo) {
                $ler = fn ($id, $unidade) => chamarApiRevisao($banco, $http, 'GET', '/' . $id . $sufixo,
                    ['unidadeId' => $unidade], [], $correlacao);
                $ausente = $ler(uuidPersistenciaCliente($banco), $ids['unidade']);
                $alheia = $ler($alheio, $ids['unidade']);
                igual(404, $ausente->status);
                igual(404, $alheia->status);
                igual($ausente->corpo, $alheia->corpo);
                igual(403, $ler($alheio, $ids['outra_unidade'])->status);
            }
        });
    });
    $suite->adicionar('Histórico exige sua permissão, ordena versões e recorta unidades nos dois instantâneos', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            [, $id] = cenarioServicoCliente($banco, $ids);
            inserirPersistenciaCliente($banco, 'cliente_unidade', ['contratante_id' => $ids['contratante'],
                'cliente_id' => $id, 'unidade_id' => $ids['outra_unidade'], 'codigo_erp_excecao' => 'RESERVADO']);
            $http = prepararControladorHttpCliente($banco, $ids, ['alterar', 'consultar']);
            $unidade = ['unidadeId' => $ids['unidade']];
            $evento = uuidPersistenciaCliente($banco);
            $edicao = chamarApiRevisao($banco, $http, 'PATCH', '/' . $id, $unidade + ['versao' => 1, 'codigoErpPadrao' => 'a'],
                ['Idempotency-Key' => uuidPersistenciaCliente($banco)], $evento);
            igual(200, $edicao->status);
            $rota = '/' . $id . '/historico';
            igual(403, chamarApiRevisao($banco, $http, 'GET', $rota, $unidade)->status);
            $historico = prepararControladorHttpCliente($banco, $ids, ['consultar_historico']);
            $pagina = chamarApiRevisao($banco, $historico, 'GET', $rota, $unidade + ['limite' => 1, 'deslocamento' => 1]);
            igual(200, $pagina->status);
            igual(1, count($pagina->corpo['itens']));
            igual(2, $pagina->corpo['itens'][0]['versaoNova']);
            igual($evento, $pagina->corpo['itens'][0]['correlacao']);
            verdadeiro(!str_contains(json_encode($pagina->corpo), 'RESERVADO'));
            igual(422, chamarApiRevisao($banco, $historico, 'GET', $rota, $unidade + ['limite' => 0])->status);
        });
    });

    $suite->adicionar('Metadados de coleção e catálogo não anunciam sincronização ou versão global', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            $http = prepararControladorHttpCliente($banco, $ids);
            foreach (['', '/catalogos/situacoes'] as $rota) {
                $lista = chamarApiRevisao($banco, $http, 'GET', $rota, ['unidadeId' => $ids['unidade']]);
                igual(200, $lista->status);
                verdadeiro(!isset($lista->cabecalhos['X-Versao'], $lista->corpo['versao']));
                verdadeiro(!isset($lista->cabecalhos['X-Situacao-Integracao']));
            }
        });
    });

    $suite->adicionar('Entradas de endereço e contato inválidas não gravam nem incrementam versão', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            [, $id] = cenarioServicoCliente($banco, $ids);
            $http = prepararControladorHttpCliente($banco, $ids, ['alterar']);
            $unidade = ['versao' => 1, 'unidadeId' => $ids['unidade']];
            $endereco = ['paisId' => $ids['pais'], 'logradouro' => 'Praça', 'semNumero' => true];
            $contato = ['meio' => 'email', 'valor' => 'a@example.test'];
            foreach ([
                ['enderecos', ['semNumero' => 'false'] + $endereco],
                ['enderecos', ['latitude' => 'incomum'] + $endereco],
                ['enderecos', ['cep' => 123] + $endereco],
                ['enderecos', ['numero' => '10'] + $endereco],
                ['enderecos', ['cidadeId' => $ids['unidade']] + $endereco],
                ['enderecos', ['bairroId' => $ids['unidade']] + $endereco],
                ['contatos', ['finalidades' => 'fiscal'] + $contato],
                ['contatos', ['finalidades' => [['tipoContatoId' => $ids['tipo_contato'], 'principal' => 'false']]] + $contato],
                ['contatos', ['aplicativosComunicacaoIds' => 1] + $contato],
            ] as [$colecao, $campos]) {
                $resposta = chamarApiRevisao($banco, $http, 'POST', '/' . $id . '/' . $colecao, $unidade + $campos,
                    ['Idempotency-Key' => uuidPersistenciaCliente($banco)]);
                igual(422, $resposta->status, json_encode($campos));
                igual(1, count(historicoPersistenciaCliente($banco, $id)));
            }
            $filho = uuidPersistenciaCliente($banco);
            $rota = '/' . $id . '/enderecos';
            igual(201, chamarApiRevisao($banco, $http, 'POST', $rota, $unidade + $endereco + ['id' => $filho],
                ['Idempotency-Key' => uuidPersistenciaCliente($banco)])->status);
            foreach ([['PATCH', '', ['logradouro' => null]], ['POST', '/substituicoes', $endereco]] as [$metodo, $sufixo, $campos]) {
                $resposta = chamarApiRevisao($banco, $http, $metodo, $rota . '/' . $filho . $sufixo,
                    ['versao' => 2] + $unidade + $campos, ['Idempotency-Key' => uuidPersistenciaCliente($banco)]);
                igual(422, $resposta->status);
                igual(2, count(historicoPersistenciaCliente($banco, $id)));
            }
        });
    });

    $suite->adicionar('Auditoria usa origem do servidor e respeita somente proxies configurados', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            $http = prepararControladorHttpCliente($banco, $ids, ['criar']);
            $conexao = $_SERVER['REMOTE_ADDR'] ?? null;
            $configuracao = getenv('PROXIES_CONFIAVEIS');
            try {
                putenv('PROXIES_CONFIAVEIS=192.0.2.1');
                foreach (['192.0.2.9' => '192.0.2.9', '192.0.2.1' => '198.51.100.5'] as $par => $esperado) {
                    $_SERVER['REMOTE_ADDR'] = $par;
                    $criada = chamarApiRevisao($banco, $http, 'POST', '', ['unidadeId' => $ids['unidade'],
                        'nomeAbreviado' => 'Teste', 'razaoSocial' => 'Teste Ltda'], [
                        'Idempotency-Key' => uuidPersistenciaCliente($banco), 'X-Origem' => 'cliente',
                        'X-Forwarded-For' => '203.0.113.9, 198.51.100.5', 'X-IP' => '203.0.113.9',
                    ]);
                    igual(201, $criada->status);
                    $consulta = $banco->prepare('SELECT host(ip), origem FROM auditoria_alteracao WHERE registro_id = ?');
                    $consulta->execute([$criada->corpo['id']]);
                    igual([$esperado, 'api'], $consulta->fetch(PDO::FETCH_NUM));
                }
            } finally {
                if ($conexao === null) { unset($_SERVER['REMOTE_ADDR']); } else { $_SERVER['REMOTE_ADDR'] = $conexao; }
                putenv($configuracao === false ? 'PROXIES_CONFIAVEIS' : 'PROXIES_CONFIAVEIS=' . $configuracao);
            }
        });
    });
    $suite->adicionar('Correção de filho ausente ou de outro cadastro tem o mesmo 404', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            [, $id] = cenarioServicoCliente($banco, $ids);
            $outro = prepararPersistenciaCliente($banco, 'Filho');
            [, $idOutro] = cenarioServicoCliente($banco, $outro);
            $http = prepararControladorHttpCliente($banco, $ids, ['alterar']);
            $alheio = prepararControladorHttpCliente($banco, $outro, ['alterar']);
            $filho = uuidPersistenciaCliente($banco);
            $resposta = chamarApiRevisao($banco, $alheio, 'POST', '/' . $idOutro . '/contatos', ['id' => $filho,
                'versao' => 1, 'unidadeId' => $outro['unidade'], 'meio' => 'email', 'valor' => 'a@example.test'],
                ['Idempotency-Key' => uuidPersistenciaCliente($banco)]);
            igual(201, $resposta->status);
            $correlacao = uuidPersistenciaCliente($banco);
            $corrigir = fn (string $registro) => chamarApiRevisao($banco, $http, 'PATCH', '/' . $id . '/contatos/' . $registro,
                ['unidadeId' => $ids['unidade'], 'versao' => 1, 'valor' => 'b@example.test'],
                ['Idempotency-Key' => uuidPersistenciaCliente($banco)], $correlacao);
            $ausente = $corrigir(uuidPersistenciaCliente($banco));
            $estrangeiro = $corrigir($filho);
            igual(404, $ausente->status);
            igual(404, $estrangeiro->status);
            igual($ausente->corpo, $estrangeiro->corpo);
            igual(1, count(historicoPersistenciaCliente($banco, $id)));
        });
    });

    $suite->adicionar('Duas requisições concorrentes com chaves distintas preservam o 409 de versão', static function (): void {
        testarClienteEmDuasConexoes(static function (PDO $banco, PDO $outra, array $ids): void {
            [, $id] = cenarioServicoCliente($banco, $ids);
            $primeiro = prepararControladorHttpCliente($banco, $ids, ['alterar']);
            $segundo = prepararControladorHttpCliente($outra, $ids, ['alterar']);
            $dados = ['versao' => 1, 'unidadeId' => $ids['unidade']];
            $rota = '/' . $id;
            $intercalada = null;
            $ocorreu = false;
            $banco->setAttribute(PDO::ATTR_STATEMENT_CLASS, [LeituraIntercaladaCliente::class, [
                static function (string $sql) use (&$ocorreu, &$intercalada, $outra, $segundo, $rota, $dados): void {
                    if ($ocorreu || !str_contains($sql, 'AS unidades,') || !str_contains($sql, 'FROM cliente c')) { return; }
                    $ocorreu = true;
                    $intercalada = chamarApiRevisao($outra, $segundo, 'PATCH', $rota, $dados + ['codigoErpPadrao' => 'B'],
                        ['Idempotency-Key' => uuidPersistenciaCliente($outra)]);
                },
            ]]);
            $resultado = chamarApiRevisao($banco, $primeiro, 'PATCH', $rota, $dados + ['codigoErpPadrao' => 'A'],
                ['Idempotency-Key' => uuidPersistenciaCliente($banco)]);
            igual(200, $intercalada?->status);
            igual(409, $resultado->status);
            igual('conflito_versao', $resultado->corpo['codigo']);
            igual(2, count(historicoPersistenciaCliente($outra, $id)));
        });
    });

};
