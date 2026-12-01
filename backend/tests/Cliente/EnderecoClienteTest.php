<?php

declare(strict_types=1);

use Portal\Comercial\Cliente\Dominio\EnderecoCliente;
use Portal\Comercial\Cliente\Dominio\Localidade;
use Portal\Comercial\Cliente\Dominio\NormalizadorLocalidade;
use Portal\Comercial\Cliente\Dominio\ServicoEnderecosCliente;

return static function (SuiteCore $suite): void {
    $uuid = static fn (int $n): string => sprintf('abcdefab-0000-4000-8000-%012d', $n);
    $inicio = new DateTimeImmutable('2026-01-01T00:00:00Z');
    $troca = new DateTimeImmutable('2026-02-01T00:00:00Z');
    $fim = new DateTimeImmutable('2026-03-01T00:00:00Z');
    $dados = [
        'id' => $uuid(1), 'contratanteId' => $uuid(2), 'clienteId' => $uuid(3),
        'paisId' => $uuid(4), 'estadoId' => $uuid(5), 'cidadeId' => $uuid(6), 'bairroId' => $uuid(7),
        'cep' => '62000-000', 'logradouro' => 'Rua das Flores', 'numero' => '12-A', 'complemento' => 'Casa 2',
        'semNumero' => false, 'cepGenerico' => false, 'latitude' => -3.68, 'longitude' => -40.35,
        'inicioEm' => $inicio, 'fimEm' => null, 'origem' => 'portal',
    ];
    $endereco = static fn (array $mudancas = []): EnderecoCliente => new EnderecoCliente(...array_replace($dados, $mudancas));
    $cidade = static fn (int $id, string $nome): Localidade => new Localidade($uuid($id), $uuid(2), 'cidade', $nome);
    $vinculo = static fn (int $endereco, int $tipo, bool $padrao): array => [
        'contratanteId' => $uuid(2), 'clienteId' => $uuid(3), 'enderecoId' => $uuid($endereco),
        'tipoId' => $uuid($tipo), 'padrao' => $padrao,
    ];

    $suite->adicionar('REG-CLI-015: endereço sem número preserva os demais dados e a vigência', static function () use ($endereco, $dados): void {
        $esperados = array_replace($dados, ['numero' => null, 'semNumero' => true]);
        foreach ([null, '', '  '] as $vazio) {
            $registro = $endereco(['semNumero' => true, 'numero' => $vazio]);
            foreach ($esperados as $campo => $valor) {
                igual($valor, $registro->$campo, $campo);
            }
        }
    });

    $suite->adicionar('Indicador sem número e número informado devem concordar', static function () use ($endereco): void {
        foreach ([['semNumero' => true], ['numero' => null], ['numero' => '  ']] as $dados) {
            lanca(InvalidArgumentException::class, static fn () => $endereco($dados));
        }
    });

    $suite->adicionar('REG-CLI-016: CEP da cidade mantém o logradouro manual', static function () use ($endereco): void {
        $registro = $endereco(['cepGenerico' => true, 'logradouro' => 'Estrada do Açude']);
        igual('62000-000', $registro->cep);
        igual(true, $registro->cepGenerico);
        igual('Estrada do Açude', $registro->logradouro);
    });

    $suite->adicionar('REG-CLI-017: dois vigentes do mesmo tipo trocam o padrão sem perder vínculos', static function () use ($uuid, $endereco, $vinculo): void {
        $primeiro = $endereco();
        $segundo = $endereco(['id' => $uuid(8)]);
        $vinculos = [$vinculo(1, 10, true), $vinculo(8, 10, false)];
        $vinculos[1]['observacao'] = 'mantida';
        $esperado = $vinculos;
        $esperado[0]['padrao'] = false;
        $esperado[1]['padrao'] = true;
        $servico = new ServicoEnderecosCliente();
        igual($esperado, $servico->definirPadrao($vinculos, strtoupper($segundo->id), $uuid(10)));
        igual($vinculos, $servico->definirPadrao($esperado, $primeiro->id, $uuid(10)));
    });

    $suite->adicionar('REG-CLI-018: um endereço mantém padrões independentes para vários tipos', static function () use ($uuid, $vinculo): void {
        $vinculos = [$vinculo(1, 10, true), $vinculo(1, 11, false), $vinculo(8, 11, true)];
        igual(
            [$vinculo(1, 10, true), $vinculo(1, 11, true), $vinculo(8, 11, false)],
            (new ServicoEnderecosCliente())->definirPadrao($vinculos, $uuid(1), $uuid(11)),
        );
    });

    $suite->adicionar('Troca de padrão exige vínculo existente, único e do mesmo Cliente e contratante', static function () use ($uuid, $vinculo): void {
        $servico = new ServicoEnderecosCliente();
        $alvo = $vinculo(1, 10, false);
        foreach ([
            [], [$vinculo(8, 10, true)], [$alvo, $alvo],
            [$alvo, array_replace($vinculo(8, 11, true), ['clienteId' => $uuid(99)])],
            [$alvo, array_replace($vinculo(8, 11, true), ['contratanteId' => $uuid(99)])],
        ] as $grupo) {
            lanca(InvalidArgumentException::class, static fn () => $servico->definirPadrao($grupo, $uuid(1), $uuid(10)));
        }
    });

    $suite->adicionar('REG-CLI-019: busca por nome preserva a grafia oficial completa', static function () use ($cidade, $uuid): void {
        $oficial = "  São  José ";
        $registro = $cidade(6, $oficial);
        $servico = new ServicoEnderecosCliente([$registro]);
        $resultado = $servico->corresponderLocalidade('erp', '7', 'SAO  JOSE');
        igual('encontrado', $resultado->situacao);
        igual($uuid(6), $resultado->localidade?->id);
        igual($oficial, $resultado->localidade->nomeOficial);
        igual('sao jose', $registro->nomeNormalizado);
        igual('sao jose', NormalizadorLocalidade::normalizar(" \tSA\u{0303}O\u{00a0}JOSE\u{0301}\n"));
        igual('東京', NormalizadorLocalidade::normalizar('東京'));
        igual('москва', NormalizadorLocalidade::normalizar('МОСКВА'));
        igual("بَ", NormalizadorLocalidade::normalizar("بَ"));
    });

    $suite->adicionar('REG-CLI-020: ambiguidade conserva ambos os candidatos e não seleciona localidade', static function () use ($cidade): void {
        $candidatos = [$cidade(6, 'São José'), $cidade(7, 'São José')];
        $resultado = (new ServicoEnderecosCliente($candidatos))->corresponderLocalidade('cep', '7', 'SAO JOSE');
        igual('ambiguo', $resultado->situacao);
        igual(null, $resultado->localidade);
        igual($candidatos, $resultado->candidatos);
    });

    $suite->adicionar('Equivalência exige par externo exato e prevalece sobre o nome', static function () use ($cidade, $uuid): void {
        $um = $cidade(6, 'São José');
        $outro = $cidade(7, 'Sobral');
        $servico = new ServicoEnderecosCliente([$um, $outro], [
            ['origem' => 'erp', 'codigoExterno' => '007', 'localidadeId' => $uuid(7)],
        ]);
        igual($outro, $servico->corresponderLocalidade('erp', '007', 'São José')->localidade);
        igual($um, $servico->corresponderLocalidade('cep', '007', 'São José')->localidade);
        igual($um, $servico->corresponderLocalidade('erp', '7', 'São José')->localidade);
        $ausente = $servico->corresponderLocalidade('erp', '7', 'Itapipoca');
        igual('nao_encontrado', $ausente->situacao);
        igual(null, $ausente->localidade);
        igual([], $ausente->candidatos);
    });

    $suite->adicionar('Equivalências externas conflitantes preservam os candidatos distintos', static function () use ($cidade, $uuid): void {
        $candidatos = [$cidade(6, 'Sobral'), $cidade(7, 'Fortaleza')];
        $linha = ['origem' => 'erp', 'codigoExterno' => '7', 'localidadeId' => $uuid(6)];
        $servico = new ServicoEnderecosCliente($candidatos, [$linha, $linha, array_replace($linha, ['localidadeId' => $uuid(7)])]);
        $resultado = $servico->corresponderLocalidade('erp', '7', 'Sobral');
        igual('ambiguo', $resultado->situacao);
        igual(null, $resultado->localidade);
        igual($candidatos, $resultado->candidatos);
    });

    $suite->adicionar('Catálogo recusa contratantes misturados e equivalências órfãs', static function () use ($cidade, $uuid): void {
        $cadastro = $cidade(6, 'Sobral');
        $alheia = new Localidade($uuid(7), $uuid(90), 'cidade', 'Fortaleza');
        lanca(InvalidArgumentException::class, static fn () => new ServicoEnderecosCliente([$cadastro, $alheia]));
        lanca(InvalidArgumentException::class, static fn () => new ServicoEnderecosCliente([$cadastro], [
            ['origem' => 'erp', 'codigoExterno' => 'x', 'localidadeId' => $uuid(99)],
        ]));
    });

    $suite->adicionar('Hierarquia e identificadores respeitam o nível e o contratante de cada localidade', static function () use ($endereco, $uuid, $cidade): void {
        $registro = $endereco(['cidadeId' => $cidade(6, 'Sobral')]);
        igual($uuid(6), $registro->cidadeId);
        foreach ([
            ['estadoId' => null], ['cidadeId' => null], ['bairroId' => $cidade(6, 'Sobral')],
            ['estadoId' => new Localidade($uuid(5), $uuid(90), 'estado', 'Ceará')],
            ['id' => 'inválido'], ['contratanteId' => 'x'], ['clienteId' => 'x'], ['paisId' => 'x'],
        ] as $dados) {
            lanca(InvalidArgumentException::class, static fn () => $endereco($dados));
        }
        lanca(InvalidArgumentException::class, static fn () => new Localidade($uuid(6), $uuid(2), 'rua', 'Flores'));
    });

    $suite->adicionar('Coordenadas aceitam os extremos e rejeitam valores fora dos limites ou não finitos', static function () use ($endereco): void {
        foreach ([['latitude' => -90.0, 'longitude' => 180.0], ['latitude' => 90.0, 'longitude' => -180.0]] as $limite) {
            $registro = $endereco($limite);
            igual($limite['latitude'], $registro->latitude);
            igual($limite['longitude'], $registro->longitude);
        }
        foreach ([['latitude' => -90.01], ['latitude' => 90.01], ['longitude' => -180.01], ['longitude' => 180.01], ['latitude' => NAN], ['longitude' => INF]] as $dados) {
            lanca(InvalidArgumentException::class, static fn () => $endereco($dados));
        }
    });

    $suite->adicionar('Período exige início e fim estritamente posterior quando informado', static function () use ($endereco, $inicio): void {
        lanca(TypeError::class, static fn () => $endereco(['inicioEm' => null]));
        lanca(InvalidArgumentException::class, static fn () => $endereco(['fimEm' => $inicio]));
        lanca(InvalidArgumentException::class, static fn () => $endereco(['fimEm' => $inicio->modify('-1 day')]));
    });

    $suite->adicionar('Correção parcial preserva identidade, período e campos omitidos', static function () use ($endereco, $dados, $fim): void {
        $original = $endereco(['fimEm' => $fim]);
        $alteracoes = ['semNumero' => true, 'numero' => null, 'logradouro' => 'Avenida Nova', 'complemento' => null];
        $corrigido = (new ServicoEnderecosCliente())->corrigir($original, $alteracoes);
        foreach (array_replace($dados, ['fimEm' => $fim], $alteracoes) as $campo => $valor) {
            igual($valor, $corrigido->$campo, $campo);
        }
        igual('Rua das Flores', $original->logradouro);
    });

    $suite->adicionar('Correção recusa alterar identidade ou período e revalida os dados', static function () use ($endereco, $uuid, $troca): void {
        $original = $endereco();
        $servico = new ServicoEnderecosCliente();
        foreach ([['id' => $uuid(90)], ['clienteId' => $uuid(90)], ['contratanteId' => $uuid(90)], ['inicioEm' => $troca], ['fimEm' => $troca], ['semNumero' => true]] as $dados) {
            lanca(InvalidArgumentException::class, static fn () => $servico->corrigir($original, $dados));
        }
    });

    $suite->adicionar('Substituição encerra vigência aberta, encurta fim futuro e aceita adjacência', static function () use ($endereco, $uuid, $troca, $fim): void {
        $novo = $endereco(['id' => $uuid(8), 'inicioEm' => $troca]);
        foreach ([null, $fim, $troca] as $fimAnterior) {
            $anterior = $endereco(['fimEm' => $fimAnterior]);
            [$encerrado, $sucessor] = (new ServicoEnderecosCliente())->substituir($anterior, $novo);
            igual($troca, $encerrado->fimEm);
            igual($anterior->id, $encerrado->id);
            igual($novo, $sucessor);
            igual($fimAnterior, $anterior->fimEm);
        }
    });

    $suite->adicionar('Substituição exige continuidade, ordem, novo ID e mesmo Cliente e contratante', static function () use ($endereco, $uuid, $inicio, $troca, $fim): void {
        $anterior = $endereco(['fimEm' => $troca]);
        $sucessor = ['id' => $uuid(8), 'inicioEm' => $troca];
        foreach ([['inicioEm' => $fim], ['inicioEm' => $inicio], ['id' => strtoupper($uuid(1))], ['clienteId' => $uuid(9)], ['contratanteId' => $uuid(9)]] as $dados) {
            $novo = $endereco(array_replace($sucessor, $dados));
            lanca(InvalidArgumentException::class, static fn () => (new ServicoEnderecosCliente())->substituir($anterior, $novo));
            igual($troca, $anterior->fimEm);
        }
    });

    $suite->adicionar('Endereço padrão sem data respeita a promoção futura de um endereço já vigente', static function () use ($endereco, $uuid): void {
        $agora = new DateTimeImmutable();
        $inicio = $agora->modify('-1 year');
        $troca = $agora->modify('+1 year');
        $tipo = $uuid(10);
        $a = $endereco(['inicioEm' => $inicio, 'tipos' => [['tipoId' => $tipo, 'padrao' => true]]]);
        $b = $endereco(['id' => $uuid(8), 'inicioEm' => $inicio, 'tipos' => [['tipoId' => $tipo, 'padrao' => false]]]);
        $a = $a->comPadrao($tipo, false, $troca, null);
        $b = $b->comPadrao($tipo, true, $troca, null);

        $antes = $troca->modify('-1 microsecond');
        igual([true, false], [$a->ehPadrao($tipo, $antes), $b->ehPadrao($tipo, $antes)]);
        igual([false, true], [$a->ehPadrao($tipo, $troca), $b->ehPadrao($tipo, $troca)]);
        igual([true, false], [$a->ehPadrao($tipo), $b->ehPadrao($tipo)], 'A deve continuar padrão até a promoção de B.');
    });
};
