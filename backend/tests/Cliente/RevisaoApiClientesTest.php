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


/** Simula uma linha produzida pela migração 014, sem gravar novamente o Cliente. */
function instalarReciboAntigoCliente(PDO $banco, array $ids, string $chave, string $hash): void
{
    $consulta = $banco->prepare('DELETE FROM idempotencia_http_cliente WHERE contratante_id = ? AND chave = ?
        RETURNING contratante_id, usuario_id, unidade_id, operacao, chave, permissoes, status, cabecalhos, corpo');
    $consulta->execute([$ids['contratante'], $chave]);
    $linha = $consulta->fetch(PDO::FETCH_ASSOC);
    verdadeiro(is_array($linha));
    $linha['hash_carga'] = $hash;
    inserirPersistenciaCliente($banco, 'idempotencia_http_cliente', $linha);
}

function versaoReciboAntigoCliente(PDO $banco, array $ids, string $chave): int
{
    $consulta = $banco->prepare("SELECT to_jsonb(r)->>'versao_hash' FROM idempotencia_http_cliente r
        WHERE contratante_id = ? AND chave = ?");
    $consulta->execute([$ids['contratante'], $chave]);
    return (int) $consulta->fetchColumn();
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

    $suite->adicionar('Exemplo de ambiente pede geração de segredo sem fornecer credencial pronta', static function (): void {
        $exemplo = file_get_contents(dirname(__DIR__, 3) . '/.env.exemplo');
        verdadeiro(preg_match('/^APP_SECRET=\s*$/m', $exemplo) === 1);
        verdadeiro(str_contains($exemplo, '32') && str_contains($exemplo, 'random_bytes'));
    });

    $suite->adicionar('Objetos aninhados com propriedades reordenadas recuperam o mesmo recibo', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            $http = prepararControladorHttpCliente($banco, $ids, ['criar']);
            $chave = ['Idempotency-Key' => uuidPersistenciaCliente($banco)];
            $dados = ['nomeAbreviado' => 'Offline', 'razaoSocial' => 'Offline Ltda', 'unidadeId' => $ids['unidade']];
            $enviar = fn (string $json) => chamarApiRevisao($banco, $http, 'POST', '',
                $dados + ['extensao' => json_decode($json, false, 32, JSON_THROW_ON_ERROR)], $chave);
            $primeira = $enviar('{"campos":{"texto":"1","numero":1,"indicador":true,"vazio":null},"itens":[{},[]]}');
            igual(201, $primeira->status);
            $reenvio = $enviar('{"itens":[{},[]],"campos":{"vazio":null,"indicador":true,"numero":1,"texto":"1"}}');
            igual(201, $reenvio->status);
            igual($primeira->corpo, $reenvio->corpo);
            igual($primeira->cabecalhos, $reenvio->cabecalhos);
            foreach (['{"itens":[[],[]],"campos":{"texto":"1","numero":1,"indicador":true,"vazio":null}}',
                '{"campos":{"texto":1,"numero":1,"indicador":true,"vazio":null},"itens":[{},[]]}',
                '{"campos":{"texto":"1","numero":true,"indicador":true,"vazio":null},"itens":[{},[]]}',
                '{"campos":{"texto":"1","numero":1,"indicador":null,"vazio":null},"itens":[{},[]]}'] as $diferente) {
                $conflito = $enviar($diferente);
                igual(409, $conflito->status);
                igual('conflito_idempotencia', $conflito->corpo['codigo']);
            }
        });
    });

    $suite->adicionar('Uma chave em duas conexões produz um cadastro, uma auditoria e um recibo', static function (): void {
        testarClienteEmDuasConexoes(static function (PDO $banco, PDO $outra, array $ids): void {
            $primeiro = prepararControladorHttpCliente($banco, $ids, ['criar']);
            $segundo = prepararControladorHttpCliente($outra, $ids, ['criar']);
            $dados = ['unidadeId' => $ids['unidade'], 'nomeAbreviado' => 'Concorrente', 'razaoSocial' => 'Concorrente Ltda'];
            $chave = ['Idempotency-Key' => uuidPersistenciaCliente($banco)];
            $outra->exec("SET lock_timeout = '2s'");
            $banco->beginTransaction();
            $gravada = chamarApiRevisao($banco, $primeiro, 'POST', '', $dados, $chave);
            igual(201, $gravada->status);
            $simultanea = chamarApiRevisao($outra, $segundo, 'POST', '', $dados, $chave);
            igual(409, $simultanea->status);
            igual('operacao_em_andamento', $simultanea->corpo['codigo']);
            $banco->commit();
            $reenvio = chamarApiRevisao($outra, $segundo, 'POST', '', $dados, $chave);
            igual(201, $reenvio->status);
            igual($gravada->corpo, $reenvio->corpo);
            igual($gravada->cabecalhos, $reenvio->cabecalhos);
            $conflito = chamarApiRevisao($outra, $segundo, 'POST', '', ['nomeAbreviado' => 'Diferente'] + $dados, $chave);
            igual(409, $conflito->status);
            igual('conflito_idempotencia', $conflito->corpo['codigo']);
            foreach (['cliente', 'auditoria_alteracao', 'idempotencia_http_cliente'] as $tabela) {
                $quantidade = $outra->prepare("SELECT count(*) FROM $tabela WHERE contratante_id = ?");
                $quantidade->execute([$ids['contratante']]);
                igual(1, (int) $quantidade->fetchColumn(), $tabela);
            }
        });
    });

    $suite->adicionar('Preferência de contato ausente ou alheio tem o mesmo 404 do endereço', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            [, $id] = cenarioServicoCliente($banco, $ids);
            $outro = prepararPersistenciaCliente($banco, 'outro');
            [, $idOutro] = cenarioServicoCliente($banco, $outro);
            $filho = uuidPersistenciaCliente($banco);
            $cab = ['Idempotency-Key' => uuidPersistenciaCliente($banco)];
            $privado = prepararControladorHttpCliente($banco, $outro, ['alterar']);
            igual(201, chamarApiRevisao($banco, $privado, 'POST', '/' . $idOutro . '/contatos', [
                'id' => $filho, 'unidadeId' => $outro['unidade'], 'versao' => 1,
                'meio' => 'email', 'valor' => 'outro@example.test'], $cab)->status);
            $http = prepararControladorHttpCliente($banco, $ids, ['alterar']);
            $correlacao = uuidPersistenciaCliente($banco);
            $erro = null;
            foreach ([[$filho, 'contatos', 'principal'], [uuidPersistenciaCliente($banco), 'contatos', 'principal'],
                      [uuidPersistenciaCliente($banco), 'enderecos', 'padrao']] as [$registro, $colecao, $preferencia]) {
                $resposta = chamarApiRevisao($banco, $http, 'POST', "/$id/$colecao/$registro/$preferencia",
                    ['unidadeId' => $ids['unidade'], 'versao' => 1, 'tipoId' => $ids['tipo_contato']], $cab, $correlacao);
                igual(404, $resposta->status);
                $erro ??= $resposta->corpo;
                igual($erro, $resposta->corpo);
            }
            igual(1, count(historicoPersistenciaCliente($banco, $id)));
        });
    });

    $suite->adicionar('Coordenada não finita recebe 422 antes de registrar o recibo', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            [, $id] = cenarioServicoCliente($banco, $ids);
            $http = prepararControladorHttpCliente($banco, $ids, ['alterar']);
            foreach (['latitude' => 1e309, 'longitude' => -1e309] as $campo => $extremo) {
                $resposta = chamarApiRevisao($banco, $http, 'POST', '/' . $id . '/enderecos', ['unidadeId' => $ids['unidade'],
                    'versao' => 1, 'paisId' => $ids['pais'], 'logradouro' => 'Rua', 'numero' => '10', $campo => $extremo],
                    ['Idempotency-Key' => uuidPersistenciaCliente($banco)]);
                igual(422, $resposta->status);
            }
            igual(1, count(historicoPersistenciaCliente($banco, $id)));
            $q = $banco->prepare('SELECT count(*) FROM idempotencia_http_cliente WHERE contratante_id = ?');
            $q->execute([$ids['contratante']]);
            igual(0, (int) $q->fetchColumn());
        });
    });

    $suite->adicionar('Endereço corrigido valida hierarquia e número na composição com os dados vigentes', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            [, $id] = cenarioServicoCliente($banco, $ids);
            $estado = uuidPersistenciaCliente($banco);
            $cidade = uuidPersistenciaCliente($banco);
            foreach ([['estado', $estado, 'pais_id', $ids['pais']], ['cidade', $cidade, 'estado_id', $estado]] as [$tabela, $local, $campo, $pai]) {
                inserirPersistenciaCliente($banco, $tabela, ['id' => $local, 'contratante_id' => $ids['contratante'],
                    $campo => $pai, 'nome' => $tabela, 'nome_normalizado' => $tabela]);
            }
            $http = prepararControladorHttpCliente($banco, $ids, ['alterar']);
            $registro = uuidPersistenciaCliente($banco);
            $rota = '/' . $id . '/enderecos';
            $enviar = fn (string $metodo, string $caminho, array $dados) => chamarApiRevisao($banco, $http,
                $metodo, $caminho, $dados + ['unidadeId' => $ids['unidade']], ['Idempotency-Key' => uuidPersistenciaCliente($banco)]);
            igual(201, $enviar('POST', $rota, ['id' => $registro, 'versao' => 1, 'paisId' => $ids['pais'],
                'estadoId' => $estado, 'logradouro' => 'Rua', 'numero' => '12'])->status);
            $rota .= '/' . $registro;
            igual(200, $enviar('PATCH', $rota, ['versao' => 2, 'cidadeId' => $cidade])->status);
            foreach ([['estadoId' => null], ['bairroId' => uuidPersistenciaCliente($banco), 'estadoId' => null],
                      ['semNumero' => true], ['inventado' => 'x']] as $invalido) {
                igual(422, $enviar('PATCH', $rota, ['versao' => 3] + $invalido)->status);
            }
            igual(200, $enviar('PATCH', $rota, ['versao' => 3, 'semNumero' => true, 'numero' => null])->status);
            igual(422, $enviar('PATCH', $rota, ['versao' => 4, 'numero' => ' '])->status);
            igual(4, count(historicoPersistenciaCliente($banco, $id)));
        });
    });

    $suite->adicionar('Listagem apura os conflitos dos clientes da página em uma consulta', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            [, $a] = cenarioServicoCliente($banco, $ids);
            [, $b] = cenarioServicoCliente($banco, $ids);
            foreach ([[$a, $ids['unidade']], [$b, $ids['outra_unidade']]] as [$id, $unidade]) {
                inserirPersistenciaCliente($banco, 'conflito_sincronizacao_cliente', ['contratante_id' => $ids['contratante'],
                    'cliente_id' => $id, 'unidade_id' => $unidade, 'campo' => 'razaoSocial',
                    'valor_base' => 'null', 'valor_portal' => '1', 'valor_erp' => '2', 'correlacao' => uuidPersistenciaCliente($banco)]);
            }
            $http = prepararControladorHttpCliente($banco, $ids);
            $consultas = 0;
            $banco->setAttribute(PDO::ATTR_STATEMENT_CLASS, [LeituraIntercaladaCliente::class, [
                static function (string $sql) use (&$consultas): void {
                    if (str_contains($sql, 'conflito_sincronizacao_cliente')) { $consultas++; }
                },
            ]]);
            $lista = chamarApiRevisao($banco, $http, 'GET', '', ['unidadeId' => $ids['unidade']]);
            igual(200, $lista->status);
            $estados = array_column($lista->corpo['itens'], 'situacaoIntegracao', 'id');
            igual('conflito', $estados[$a]);
            igual('pendente', $estados[$b]);
            verdadeiro($consultas <= 1, "Consultas de conflitos: $consultas.");
        });
    });

    $suite->adicionar('Recibo 014 de carga inequívoca recupera a resposta e é promovido uma vez', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            $http = prepararControladorHttpCliente($banco, $ids, ['criar']);
            $chave = uuidPersistenciaCliente($banco);
            $cab = ['Idempotency-Key' => $chave];
            $dados = ['nomeAbreviado' => 'Legado', 'razaoSocial' => 'Legado Ltda', 'unidadeId' => $ids['unidade']];
            $original = chamarApiRevisao($banco, $http, 'POST', '', $dados, $cab);
            igual(201, $original->status);
            igual(2, versaoReciboAntigoCliente($banco, $ids, $chave));
            instalarReciboAntigoCliente($banco, $ids, $chave, hash('sha256', json_encode($dados, JSON_THROW_ON_ERROR)));
            igual(1, versaoReciboAntigoCliente($banco, $ids, $chave));
            $outra = chamarApiRevisao($banco, $http, 'POST', '', ['nomeAbreviado' => 'Divergente'] + $dados, $cab);
            igual(409, $outra->status);
            igual('conflito_idempotencia', $outra->corpo['codigo']);
            igual(1, versaoReciboAntigoCliente($banco, $ids, $chave));
            $repetida = chamarApiRevisao($banco, $http, 'POST', '', array_reverse($dados, true), $cab);
            igual(201, $repetida->status);
            igual($original->corpo, $repetida->corpo);
            igual($original->cabecalhos, $repetida->cabecalhos);
            igual(2, versaoReciboAntigoCliente($banco, $ids, $chave));
            igual(1, count(historicoPersistenciaCliente($banco, $original->corpo['id'])));
        });
    });

    $suite->adicionar('Recibo 014 que perdeu o tipo do objeto nunca escolhe o primeiro reenvio', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            $http = prepararControladorHttpCliente($banco, $ids, ['criar']);
            $chave = uuidPersistenciaCliente($banco);
            $cab = ['Idempotency-Key' => $chave];
            $dados = ['nomeAbreviado' => 'Legado', 'razaoSocial' => 'Legado Ltda', 'unidadeId' => $ids['unidade']];
            $original = chamarApiRevisao($banco, $http, 'POST', '', ['extensao' => [(object) []]] + $dados, $cab);
            igual(201, $original->status);
            // A fronteira R1 serializava tanto [{}] quanto [[]] como [[]].
            $hashV1 = hash('sha256', json_encode(['extensao' => [[]]] + $dados, JSON_THROW_ON_ERROR));
            instalarReciboAntigoCliente($banco, $ids, $chave, $hashV1);
            foreach ([[[]], [(object) []], [[]]] as $semProva) {
                $resposta = chamarApiRevisao($banco, $http, 'POST', '', ['extensao' => $semProva] + $dados, $cab);
                igual(409, $resposta->status);
                igual('recibo_legado_ambiguo', $resposta->corpo['codigo']);
            }
            igual(1, versaoReciboAntigoCliente($banco, $ids, $chave));
            igual(1, count(historicoPersistenciaCliente($banco, $original->corpo['id'])));
            $q = $banco->prepare('SELECT count(*) FROM cliente WHERE contratante_id = ?');
            $q->execute([$ids['contratante']]);
            igual(1, (int) $q->fetchColumn());
        });
    });

    $suite->adicionar('Migração 015 promove o recibo R2 de [{}] e conserva a promoção na reaplicação', static function (): void {
        testarClienteEmDuasConexoes(static function (PDO $banco, PDO $outra, array $ids): void {
            $banco->exec('CREATE TEMP TABLE idempotencia_http_cliente (LIKE public.idempotencia_http_cliente INCLUDING ALL)');
            $http = prepararControladorHttpCliente($banco, $ids, ['criar']);
            $chave = uuidPersistenciaCliente($banco);
            $cab = ['Idempotency-Key' => $chave];
            $dados = ['extensao' => [(object) []], 'nomeAbreviado' => 'R2', 'razaoSocial' => 'R2 Ltda', 'unidadeId' => $ids['unidade']];
            $original = chamarApiRevisao($banco, $http, 'POST', '', $dados, $cab);
            igual(201, $original->status);
            $hashR2 = hash('sha256', json_encode($dados, JSON_THROW_ON_ERROR));
            igual($hashR2, $banco->query('SELECT hash_carga FROM idempotencia_http_cliente')->fetchColumn());
            // Só a tabela temporária volta ao esquema 014. A 015 roda integralmente.
            $banco->exec('ALTER TABLE pg_temp.idempotencia_http_cliente DROP COLUMN versao_hash');
            $migracao = file_get_contents(__DIR__ . '/../../migrations/015_versionar_hash_idempotencia_http_cliente.sql');
            $banco->exec($migracao);
            igual(1, versaoReciboAntigoCliente($banco, $ids, $chave));

            $repetida = chamarApiRevisao($banco, $http, 'POST', '', $dados, $cab);
            igual(201, $repetida->status);
            igual($original->corpo, $repetida->corpo);
            igual($original->cabecalhos, $repetida->cabecalhos);
            igual(2, versaoReciboAntigoCliente($banco, $ids, $chave));
            $banco->exec($migracao);
            igual(2, versaoReciboAntigoCliente($banco, $ids, $chave));
            foreach (['cliente', 'auditoria_alteracao', 'idempotencia_http_cliente'] as $tabela) {
                $consulta = $banco->prepare("SELECT count(*) FROM $tabela WHERE contratante_id = ?");
                $consulta->execute([$ids['contratante']]);
                igual(1, (int) $consulta->fetchColumn(), $tabela);
            }
        });
    });

    $suite->adicionar('Coincidência com o hash atual conserva perdas de tipo R1 e de precisão R2', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            $http = prepararControladorHttpCliente($banco, $ids, ['criar']);
            foreach ([
                // O R1 também podia guardar este digest se o objeto chegasse em ordem a, z.
                ['itens' => [[]], 'objeto' => (object) ['a' => 1, 'z' => 2]],
                // Mesmo o R2 reduzia 0.10000000000000001 a 0.1.
                ['itens' => [(object) []], 'extensaoDecimal' => 0.1],
            ] as $extensoes) {
                $chave = uuidPersistenciaCliente($banco);
                $cab = ['Idempotency-Key' => $chave];
                $dados = $extensoes + ['nomeAbreviado' => 'Antigo', 'razaoSocial' => 'Antigo Ltda', 'unidadeId' => $ids['unidade']];
                ksort($dados, SORT_STRING);
                $original = chamarApiRevisao($banco, $http, 'POST', '', $dados, $cab);
                igual(201, $original->status);
                instalarReciboAntigoCliente($banco, $ids, $chave, hash('sha256', json_encode($dados, JSON_THROW_ON_ERROR)));
                if (isset($dados['objeto'])) { $dados['objeto'] = (object) ['z' => 2, 'a' => 1]; }
                $repetida = chamarApiRevisao($banco, $http, 'POST', '', $dados, $cab);
                igual(409, $repetida->status);
                igual('recibo_legado_ambiguo', $repetida->corpo['codigo']);
                igual(1, versaoReciboAntigoCliente($banco, $ids, $chave));
                igual(1, count(historicoPersistenciaCliente($banco, $original->corpo['id'])));
            }
        });
    });

    $suite->adicionar('Ordem histórica de objeto R1 não comprovável devolve conflito inconclusivo sem escrita', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            $http = prepararControladorHttpCliente($banco, $ids, ['criar']);
            $chave = uuidPersistenciaCliente($banco);
            $cab = ['Idempotency-Key' => $chave];
            $dados = ['extensao' => (object) ['z' => 1, 'a' => 2], 'nomeAbreviado' => 'R1',
                'razaoSocial' => 'R1 Ltda', 'unidadeId' => $ids['unidade']];
            $original = chamarApiRevisao($banco, $http, 'POST', '', $dados, $cab);
            igual(201, $original->status);
            $hashR1 = hash('sha256', json_encode($dados, JSON_THROW_ON_ERROR));
            instalarReciboAntigoCliente($banco, $ids, $chave, $hashR1);
            $dados['extensao'] = (object) ['a' => 2, 'z' => 1];
            $repetida = chamarApiRevisao($banco, $http, 'POST', '', $dados, $cab);
            igual(409, $repetida->status);
            igual('legado_inconclusivo', $repetida->corpo['codigo']);
            igual(1, versaoReciboAntigoCliente($banco, $ids, $chave));
            $consulta = $banco->prepare('SELECT hash_carga FROM idempotencia_http_cliente WHERE contratante_id = ? AND chave = ?');
            $consulta->execute([$ids['contratante'], $chave]);
            igual($hashR1, $consulta->fetchColumn());
            igual(1, count(historicoPersistenciaCliente($banco, $original->corpo['id'])));
            $consulta = $banco->prepare('SELECT count(*) FROM cliente WHERE contratante_id = ?');
            $consulta->execute([$ids['contratante']]);
            igual(1, (int) $consulta->fetchColumn());
        });
    });

    $suite->adicionar('Inclusão e substituição rejeitam chaves desconhecidas nos vínculos internos', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            [, $id] = cenarioServicoCliente($banco, $ids);
            $http = prepararControladorHttpCliente($banco, $ids, ['alterar']);
            $tipoEndereco = uuidPersistenciaCliente($banco);
            inserirPersistenciaCliente($banco, 'tipo_endereco', ['id' => $tipoEndereco, 'contratante_id' => $ids['contratante'],
                'codigo' => 'postal', 'nome' => 'Postal']);
            $versao = 1;
            foreach ([
                ['contatos', ['meio' => 'email', 'valor' => 'x@example.test'], 'finalidades',
                    ['tipoContatoId' => $ids['tipo_contato'], 'principal' => false], 'princial'],
                ['enderecos', ['paisId' => $ids['pais'], 'logradouro' => 'Rua', 'numero' => '5'], 'tipos',
                    ['tipoId' => $tipoEndereco, 'padrao' => false], 'padao'],
            ] as [$colecao, $cadastro, $campo, $vinculo, $erro]) {
                $rota = '/' . $id . '/' . $colecao;
                $filho = uuidPersistenciaCliente($banco);
                $incluir = fn ($rota, $dados) => chamarApiRevisao($banco, $http, 'POST', $rota,
                    $dados + ['unidadeId' => $ids['unidade']], ['Idempotency-Key' => uuidPersistenciaCliente($banco)]);
                $dados = $cadastro + ['id' => $filho, 'versao' => $versao, 'inicioEm' => '2026-01-01T00:00:00Z'];
                $errado = [array_key_first($vinculo) => reset($vinculo), $erro => true];
                igual(422, $incluir($rota, $dados + [$campo => [$errado]])->status);
                igual(201, $incluir($rota, $dados + [$campo => [$vinculo]])->status);
                $versao++;
                $substituir = $cadastro + ['id' => uuidPersistenciaCliente($banco), 'versao' => $versao, 'inicioEm' => '2026-02-01T00:00:00Z'];
                igual(422, $incluir("$rota/$filho/substituicoes", $substituir + [$campo => [$vinculo + [$erro => true]]])->status);
                $correcao = chamarApiRevisao($banco, $http, 'PATCH', "$rota/$filho", [
                    'unidadeId' => $ids['unidade'], 'versao' => $versao, $campo => [$errado]],
                    ['Idempotency-Key' => uuidPersistenciaCliente($banco)]);
                igual(422, $correcao->status);
            }
            igual(3, count(historicoPersistenciaCliente($banco, $id)));
        });
    });

    $suite->adicionar('HTTP rejeita números sem representação antes de interpretar a carga', static function (): void {
        $reserva = stream_socket_server('tcp://127.0.0.1:0');
        $endereco = stream_socket_get_name($reserva, false);
        fclose($reserva);
        $porta = (int) substr(strrchr($endereco, ':'), 1);
        $processo = proc_open([PHP_BINARY, '-S', $endereco, __DIR__ . '/../../public/index.php'],
            [1 => ['file', '/dev/null', 'a'], 2 => ['file', '/dev/null', 'a']], $canais);
        try {
            for ($tentativa = 0; $tentativa < 100; $tentativa++) {
                $pronto = @fsockopen('127.0.0.1', $porta, $errno, $erro, 0.2);
                if ($pronto) { fclose($pronto); break; }
                usleep(10000);
            }
            $enviar = static function (string $valor) use ($endereco): array {
                $contexto = stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true,
                    'header' => "Content-Type: application/json\r\nConnection: close\r\n",
                    'content' => '{"valor":' . $valor . '}', 'timeout' => 5]]);
                $saida = file_get_contents("http://$endereco/api/clientes", false, $contexto);
                $cabecalhos = http_get_last_response_headers();
                preg_match('/^HTTP\/\S+ (\d+)/', $cabecalhos[0], $codigo);
                return [(int) $codigo[1], json_decode($saida, true, flags: JSON_THROW_ON_ERROR)];
            };
            foreach (['9223372036854775808', '9223372036854775809', '-9223372036854775809',
                      '0.10000000000000001', '9007199254740993.0', '1e-9999'] as $numero) {
                [$status, $erro] = $enviar($numero);
                igual(422, $status, $numero);
                igual('numero_json_invalido', $erro['codigo']);
                verdadeiro(is_string($erro['correlacao']));
            }
            foreach (['9223372036854775807', '-9223372036854775808', '0.1', '0.1000', '1e-4',
                      '"9223372036854775808"', '"texto com \\"9223372036854775809\\""'] as $valido) {
                [$status] = $enviar($valido);
                igual(401, $status, "$valido deveria chegar à autenticação.");
            }
        } finally {
            proc_terminate($processo);
            proc_close($processo);
        }
    });

};
