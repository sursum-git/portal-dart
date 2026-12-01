<?php

declare(strict_types=1);

use Portal\Comercial\Cliente\Dominio\EnderecoCliente;
use Portal\Comercial\Cliente\Dominio\Localidade;
use Portal\Comercial\Cliente\Dominio\NormalizadorLocalidade;
use Portal\Comercial\Cliente\Dominio\ResultadoCorrespondenciaLocalidade;
use Portal\Comercial\Cliente\Dominio\ServicoEnderecosCliente;

return static function (SuiteCore $suite): void {
    $contratanteId = '11111111-1111-4111-8111-111111111111';
    $clienteId = '22222222-2222-4222-8222-222222222222';
    $paisId = '33333333-3333-4333-8333-333333333333';
    $estadoId = '44444444-4444-4444-8444-444444444444';
    $cidadeId = '55555555-5555-4555-8555-555555555555';
    $bairroId = '66666666-6666-4666-8666-666666666666';

    $criarEndereco = static function (
        string $id = '77777777-7777-4777-8777-777777777777',
        string $logradouro = 'Rua das Flores',
        ?string $numero = '10',
        bool $semNumero = false,
        ?string $cep = '60000-000',
        bool $cepGenerico = false,
        string $inicio = '2026-01-01T00:00:00Z',
        ?string $fim = null,
    ) use ($contratanteId, $clienteId, $paisId, $estadoId, $cidadeId, $bairroId): EnderecoCliente {
        return EnderecoCliente::criar(
            id: $id,
            contratanteId: $contratanteId,
            clienteId: $clienteId,
            paisId: $paisId,
            estadoId: $estadoId,
            cidadeId: $cidadeId,
            bairroId: $bairroId,
            cep: $cep,
            logradouro: $logradouro,
            numero: $numero,
            complemento: null,
            semNumero: $semNumero,
            cepGenerico: $cepGenerico,
            latitude: -3.7319,
            longitude: -38.5267,
            inicioEm: new DateTimeImmutable($inicio),
            fimEm: $fim === null ? null : new DateTimeImmutable($fim),
            origem: 'portal',
        );
    };

    $suite->adicionar('Normalização Unicode iguala acentos caixa e espaços sem alterar nome oficial', static function () use (
        $contratanteId,
        $cidadeId,
    ): void {
        $normalizador = new NormalizadorLocalidade();
        igual('sao jose', $normalizador->normalizar("  São\u{00A0}  José  "));
        igual($normalizador->normalizar('São José'), $normalizador->normalizar('SAO  JOSE'));

        $localidade = Localidade::criar($cidadeId, $contratanteId, 'cidade', 'São José', $normalizador);
        igual('São José', $localidade->nomeOficial());
        igual('sao jose', $localidade->nomeNormalizado());
    });

    $suite->adicionar('Correspondência inequívoca encontra localidade por variação do nome', static function () use (
        $contratanteId,
        $cidadeId,
    ): void {
        $normalizador = new NormalizadorLocalidade();
        $cidade = Localidade::criar($cidadeId, $contratanteId, 'cidade', 'São José', $normalizador);
        $servico = new ServicoEnderecosCliente($normalizador, [$cidade]);

        $resultado = $servico->corresponderLocalidade('erp', '', 'SAO  JOSE');

        igual(ResultadoCorrespondenciaLocalidade::ENCONTRADO, $resultado->situacao());
        igual($cidadeId, $resultado->localidadeId());
        igual([], $resultado->candidatos());
    });

    $suite->adicionar('Duas localidades possíveis retornam ambiguidade sem escolher ID', static function () use (
        $contratanteId,
        $cidadeId,
    ): void {
        $normalizador = new NormalizadorLocalidade();
        $outraCidadeId = '88888888-8888-4888-8888-888888888888';
        $servico = new ServicoEnderecosCliente($normalizador, [
            Localidade::criar($cidadeId, $contratanteId, 'cidade', 'São José', $normalizador),
            Localidade::criar($outraCidadeId, $contratanteId, 'cidade', 'Sao Jose', $normalizador),
        ]);

        $resultado = $servico->corresponderLocalidade('receita', '', 'São José');

        igual(ResultadoCorrespondenciaLocalidade::AMBIGUO, $resultado->situacao());
        igual(null, $resultado->localidadeId());
        igual([$cidadeId, $outraCidadeId], $resultado->candidatos());
    });

    $suite->adicionar('Código externo da origem resolve nome ambíguo sem fundir localidades', static function () use (
        $contratanteId,
        $cidadeId,
    ): void {
        $normalizador = new NormalizadorLocalidade();
        $outraCidadeId = '88888888-8888-4888-8888-888888888888';
        $servico = new ServicoEnderecosCliente(
            $normalizador,
            [
                Localidade::criar($cidadeId, $contratanteId, 'cidade', 'São José', $normalizador),
                Localidade::criar($outraCidadeId, $contratanteId, 'cidade', 'Sao Jose', $normalizador),
            ],
            [[
                'origem' => 'erp',
                'codigoExterno' => 'CE-2301',
                'nomeExterno' => 'São José',
                'localidadeId' => $cidadeId,
            ]],
        );

        $resultado = $servico->corresponderLocalidade('erp', 'CE-2301', 'São José');

        igual(ResultadoCorrespondenciaLocalidade::ENCONTRADO, $resultado->situacao());
        igual($cidadeId, $resultado->localidadeId());
    });

    $suite->adicionar('Localidade desconhecida retorna não encontrado', static function (): void {
        $servico = new ServicoEnderecosCliente(new NormalizadorLocalidade());
        $resultado = $servico->corresponderLocalidade('cep', '999', 'Lugar Ausente');

        igual(ResultadoCorrespondenciaLocalidade::NAO_ENCONTRADO, $resultado->situacao());
        igual(null, $resultado->localidadeId());
        igual([], $resultado->candidatos());
    });

    $suite->adicionar('Endereço sem número mantém número vazio', static function () use ($criarEndereco): void {
        $endereco = $criarEndereco(numero: '  ', semNumero: true);

        verdadeiro($endereco->semNumero());
        igual(null, $endereco->numero());
    });

    $suite->adicionar('CEP genérico preserva logradouro informado manualmente', static function () use ($criarEndereco): void {
        $endereco = $criarEndereco(
            logradouro: 'Acesso lateral informado pelo usuário',
            cep: '60000-000',
            cepGenerico: true,
        );

        verdadeiro($endereco->cepGenerico());
        igual('60000000', $endereco->cep());
        igual('Acesso lateral informado pelo usuário', $endereco->logradouro());
    });

    $suite->adicionar('Vários endereços e tipos são preservados e somente o padrão escolhido muda', static function (): void {
        $servico = new ServicoEnderecosCliente(new NormalizadorLocalidade());
        $enderecoUm = '77777777-7777-4777-8777-777777777777';
        $enderecoDois = '88888888-8888-4888-8888-888888888888';
        $fiscal = '99999999-9999-4999-8999-999999999999';
        $entrega = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        $vinculos = [
            ['enderecoId' => $enderecoUm, 'tipoId' => $fiscal, 'padrao' => true],
            ['enderecoId' => $enderecoDois, 'tipoId' => $fiscal, 'padrao' => false],
            ['enderecoId' => $enderecoUm, 'tipoId' => $entrega, 'padrao' => true],
        ];

        $alterados = $servico->definirPadrao($vinculos, $enderecoDois, $fiscal);

        igual(3, count($alterados));
        igual(false, $alterados[0]['padrao']);
        igual(true, $alterados[1]['padrao']);
        igual(true, $alterados[2]['padrao']);
    });

    $suite->adicionar('Correção de endereço preserva identidade e período', static function () use ($criarEndereco): void {
        $servico = new ServicoEnderecosCliente(new NormalizadorLocalidade());
        $original = $criarEndereco();

        $corrigido = $servico->corrigir($original, [
            'logradouro' => 'Rua das Flores Corrigida',
            'numero' => null,
            'semNumero' => true,
        ]);

        igual($original->id(), $corrigido->id());
        igual($original->inicioEm(), $corrigido->inicioEm());
        igual($original->fimEm(), $corrigido->fimEm());
        igual('Rua das Flores Corrigida', $corrigido->logradouro());
        igual(null, $corrigido->numero());
        igual('Rua das Flores', $original->logradouro());
    });

    $suite->adicionar('Substituição encerra endereço anterior e abre outro registro', static function () use ($criarEndereco): void {
        $servico = new ServicoEnderecosCliente(new NormalizadorLocalidade());
        $anterior = $criarEndereco();
        $novo = $criarEndereco(
            id: '88888888-8888-4888-8888-888888888888',
            logradouro: 'Avenida Nova',
            inicio: '2026-06-01T00:00:00Z',
        );

        [$encerrado, $vigente] = $servico->substituir($anterior, $novo);

        igual($anterior->id(), $encerrado->id());
        igual($novo->inicioEm(), $encerrado->fimEm());
        igual($novo->id(), $vigente->id());
        igual(null, $vigente->fimEm());
    });
};
