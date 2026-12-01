<?php

declare(strict_types=1);

use Portal\Comercial\Cliente\Dominio\DocumentoCliente;
use Portal\Comercial\Cliente\Dominio\PeriodoSobreposto;
use Portal\Comercial\Cliente\Dominio\ServicoDocumentosCliente;
use Portal\Comercial\Cliente\Dominio\TipoDocumento;

return static function (SuiteCore $suite): void {
    $contratanteId = '10000000-0000-4000-8000-000000000001';
    $clienteId = '20000000-0000-4000-8000-000000000001';
    $tipoId = '30000000-0000-4000-8000-000000000001';
    $documentoId = '40000000-0000-4000-8000-000000000001';
    $novoId = '40000000-0000-4000-8000-000000000002';

    $tipo = static fn (
        ?string $padrao = null,
        bool $enviarComMascara = false,
        ?string $mascara = '##.###.###/####-##',
        ?string $id = null,
        ?string $contratante = null,
        bool $ativo = true,
    ): TipoDocumento => TipoDocumento::criar(
        $id ?? $tipoId, $contratante ?? $contratanteId, 'cnpj', 'CNPJ', $mascara, $enviarComMascara, $padrao, $ativo,
    );

    $documento = static fn (
        TipoDocumento $tipo,
        string $valor = '12.345.678/0001-90',
        string $inicio = '2026-01-01T00:00:00Z',
        ?string $fim = null,
        ?string $id = null,
        ?string $cliente = null,
        ?string $contratante = null,
    ): DocumentoCliente => DocumentoCliente::criar(
        $id ?? $documentoId,
        $contratante ?? $contratanteId,
        $cliente ?? $clienteId,
        $tipo,
        $valor,
        new DateTimeImmutable($inicio),
        $fim === null ? null : new DateTimeImmutable($fim),
        'erp',
    );

    $suite->adicionar('Tipo de documento preserva a configuração do catálogo', static function () use ($tipo, $tipoId, $contratanteId): void {
        $configuracao = $tipo(padrao: 'ISENTO', enviarComMascara: true, ativo: false);

        igual($tipoId, $configuracao->id());
        igual($contratanteId, $configuracao->contratanteId());
        igual('cnpj', $configuracao->codigo());
        igual('CNPJ', $configuracao->nome());
        igual('##.###.###/####-##', $configuracao->mascara());
        igual(true, $configuracao->enviarComMascara());
        igual('ISENTO', $configuracao->valorPadrao());
        igual(false, $configuracao->ativo());
    });

    $suite->adicionar('REG-CLI-008: documento ausente usa o padrão em leitura', static function () use ($tipo): void {
        $servico = new ServicoDocumentosCliente();

        igual('12345678000190', $servico->valorEfetivo(null, $tipo(padrao: '12345678000190')));
        igual(null, $servico->valorEfetivo(null, $tipo()));
    });

    $suite->adicionar('REG-CLI-008: documento informado prevalece sobre o padrão', static function () use ($tipo, $documento): void {
        $servico = new ServicoDocumentosCliente();
        $configuracao = $tipo(padrao: 'ISENTO');

        igual('12345678000190', $servico->valorEfetivo($documento($configuracao), $configuracao));
    });

    $suite->adicionar('REG-CLI-009: integração aplica a máscara quando configurada', static function () use ($tipo): void {
        $servico = new ServicoDocumentosCliente();

        igual('12.345.678/0001-90', $servico->formatarIntegracao('12345678000190', $tipo(enviarComMascara: true)));
    });

    $suite->adicionar('REG-CLI-010: integração envia o valor puro quando configurada', static function () use ($tipo): void {
        $servico = new ServicoDocumentosCliente();

        igual('12345678000190', $servico->formatarIntegracao('12345678000190', $tipo()));
        igual('12345678000190', $servico->formatarIntegracao('12.345.678/0001-90', $tipo()));
    });

    $suite->adicionar('REG-CLI-011: aceita vigências adjacentes e períodos separados fora da ordem', static function () use ($tipo, $documento, $novoId): void {
        $servico = new ServicoDocumentosCliente();
        $configuracao = $tipo();
        $primeiro = $documento($configuracao, fim: '2026-02-01T00:00:00Z');
        $adjacente = $documento($configuracao, inicio: '2026-01-31T21:00:00-03:00', fim: '2026-03-01T00:00:00Z', id: $novoId);
        $comIntervalo = $documento($configuracao, inicio: '2026-04-01T00:00:00Z', id: '40000000-0000-4000-8000-000000000003');

        $servico->validarVigencias([$comIntervalo, $adjacente, $primeiro]);
    });

    $suite->adicionar('REG-CLI-012: rejeita interseção com período aberto ou encerrado', static function () use ($tipo, $documento, $novoId): void {
        $servico = new ServicoDocumentosCliente();
        $configuracao = $tipo();
        $novo = $documento($configuracao, inicio: '2026-02-01T00:00:00Z', id: $novoId);

        foreach ([null, '2026-03-01T00:00:00Z'] as $fim) {
            $anterior = $documento($configuracao, fim: $fim);
            $erro = lanca(PeriodoSobreposto::class, static fn () => $servico->validarVigencias([$novo, $anterior]));

            verdadeiro(str_contains($erro->getMessage(), 'sobreposta'));
        }
    });

    $suite->adicionar('REG-CLI-012: sobreposição é verificada por contratante, Cliente e tipo', static function () use ($tipo, $documento): void {
        $servico = new ServicoDocumentosCliente();
        $outroContratante = '10000000-0000-4000-8000-000000000002';
        $outroCliente = '20000000-0000-4000-8000-000000000002';
        $outroTipo = $tipo(id: '30000000-0000-4000-8000-000000000002');

        $servico->validarVigencias([
            $documento($tipo()),
            $documento($tipo(), id: '40000000-0000-4000-8000-000000000002', cliente: $outroCliente),
            $documento($outroTipo, id: '40000000-0000-4000-8000-000000000003'),
            $documento($tipo(contratante: $outroContratante), id: '40000000-0000-4000-8000-000000000004', contratante: $outroContratante),
        ]);
    });

    $suite->adicionar('Vigência exige fim posterior ao início', static function () use ($tipo, $documento): void {
        $configuracao = $tipo();

        lanca(InvalidArgumentException::class, static fn () => $documento($configuracao, fim: '2026-01-01T00:00:00Z'));
        lanca(InvalidArgumentException::class, static fn () => $documento($configuracao, fim: '2025-12-31T00:00:00Z'));
    });

    $suite->adicionar('Documento exige tipo pertencente ao mesmo contratante', static function () use ($tipo, $documento): void {
        $configuracao = $tipo(contratante: '10000000-0000-4000-8000-000000000002');

        lanca(InvalidArgumentException::class, static fn () => $documento($configuracao));
    });

    $suite->adicionar('Tipo e documento exigem identificadores UUID', static function () use ($tipo, $documento): void {
        lanca(InvalidArgumentException::class, static fn () => $tipo(id: 'cnpj'));
        lanca(InvalidArgumentException::class, static fn () => $tipo(contratante: 'contratante'));
        lanca(InvalidArgumentException::class, static fn () => $documento($tipo(), id: 'documento'));
        lanca(InvalidArgumentException::class, static fn () => $documento($tipo(), cliente: 'cliente'));
    });

    $suite->adicionar('REG-CLI-013: valor especial fica íntegro em leitura, documento e saídas', static function () use ($tipo, $documento): void {
        $servico = new ServicoDocumentosCliente();
        $configuracao = $tipo(padrao: 'ISENTO', enviarComMascara: true);

        igual('ISENTO', $servico->valorEfetivo(null, $configuracao));
        igual('ISENTO', $documento($configuracao, valor: 'ISENTO')->valorPuro());
        igual('ISENTO', $servico->formatarExibicao('ISENTO', $configuracao));
        igual('ISENTO', $servico->formatarIntegracao('ISENTO', $configuracao));
        igual('ISEN-TO', $documento($configuracao, valor: 'ISEN-TO')->valorPuro());
    });

    $suite->adicionar('REG-CLI-014: entrada mascarada é armazenada pura e exibida com máscara', static function () use ($tipo, $documento): void {
        $servico = new ServicoDocumentosCliente();
        $configuracao = $tipo();
        $registro = $documento($configuracao);

        igual('12345678000190', $registro->valorPuro());
        igual('12.345.678/0001-90', $servico->formatarExibicao($registro->valorPuro(), $configuracao));
    });

    $suite->adicionar('Máscara configurada reconhece caracteres Unicode e literais', static function () use ($tipo, $documento): void {
        $servico = new ServicoDocumentosCliente();
        $configuracao = $tipo(mascara: 'REF[##]+#');

        igual('ÁB7', $documento($configuracao, valor: 'REF[ÁB]+7')->valorPuro());
        igual('REF[ÁB]+7', $servico->formatarExibicao('ÁB7', $configuracao));
    });

    $suite->adicionar('Tipos sem máscara preservam o valor informado', static function () use ($tipo, $documento): void {
        $servico = new ServicoDocumentosCliente();
        $configuracao = $tipo(enviarComMascara: true, mascara: null);

        igual('ABC-123', $documento($configuracao, valor: 'ABC-123')->valorPuro());
        igual('ABC-123', $servico->formatarIntegracao('ABC-123', $configuracao));
    });

    $suite->adicionar('Máscara literal sem marcador preserva o documento e a integração sem máscara', static function () use ($tipo, $documento): void {
        $servico = new ServicoDocumentosCliente();
        $configuracao = $tipo(mascara: 'ISENTO');

        igual('ISENTO', $documento($configuracao, valor: 'ISENTO')->valorPuro());
        igual('ISENTO', $servico->formatarIntegracao('ISENTO', $configuracao));
    });

    $suite->adicionar('Máscara literal sem marcador preserva a exibição e a integração com máscara', static function () use ($tipo): void {
        $servico = new ServicoDocumentosCliente();
        $configuracao = $tipo(enviarComMascara: true, mascara: 'ISENTO');

        igual('', $servico->formatarExibicao('', $configuracao));
        igual('', $servico->formatarIntegracao('', $configuracao));
        igual('ISENTO', $servico->formatarExibicao('ISENTO', $configuracao));
    });

    $suite->adicionar('REG-CLI-029: correção altera somente o valor puro', static function () use ($tipo, $documento, $documentoId, $contratanteId, $clienteId): void {
        $servico = new ServicoDocumentosCliente();
        $configuracao = $tipo();
        $original = $documento($configuracao, fim: '2026-02-01T00:00:00Z');

        $corrigido = $servico->corrigir($original, '98.765.432/0001-10');

        igual('98765432000110', $corrigido->valorPuro());
        igual('12345678000190', $original->valorPuro());
        igual($documentoId, $corrigido->id());
        igual($contratanteId, $corrigido->contratanteId());
        igual($clienteId, $corrigido->clienteId());
        igual($configuracao, $corrigido->tipo());
        igual($original->inicioEm(), $corrigido->inicioEm());
        igual($original->fimEm(), $corrigido->fimEm());
        igual('erp', $corrigido->origem());
    });

    $suite->adicionar('REG-CLI-029: substituição encerra um documento no início do próximo', static function () use ($tipo, $documento, $novoId): void {
        $servico = new ServicoDocumentosCliente();
        $anterior = $documento($tipo());
        $novo = $documento($tipo(), valor: '98.765.432/0001-10', inicio: '2026-02-01T00:00:00Z', id: $novoId);

        [$encerrado, $vigente] = $servico->substituir($anterior, $novo);

        igual($anterior->id(), $encerrado->id());
        igual($anterior->contratanteId(), $encerrado->contratanteId());
        igual($anterior->clienteId(), $encerrado->clienteId());
        igual($anterior->tipo(), $encerrado->tipo());
        igual($anterior->valorPuro(), $encerrado->valorPuro());
        igual($anterior->inicioEm(), $encerrado->inicioEm());
        igual($anterior->origem(), $encerrado->origem());
        igual($novo->inicioEm(), $encerrado->fimEm());
        igual(null, $anterior->fimEm());
        igual($novo, $vigente);
        igual(null, $vigente->fimEm());
        $servico->validarVigencias([$encerrado, $vigente]);
    });

    $suite->adicionar('Substituição antecipa o fim programado para o início do novo documento', static function () use ($tipo, $documento, $novoId): void {
        $servico = new ServicoDocumentosCliente();
        $configuracao = $tipo();
        $anterior = $documento($configuracao, fim: '2026-07-01T00:00:00Z');
        $novo = $documento($configuracao, inicio: '2026-04-01T00:00:00Z', id: $novoId);

        [$encerrado, $vigente] = $servico->substituir($anterior, $novo);

        igual($anterior->id(), $encerrado->id());
        igual('2026-04-01', $encerrado->fimEm()?->format('Y-m-d'));
        igual('2026-07-01', $anterior->fimEm()?->format('Y-m-d'));
        igual($novo, $vigente);
        $servico->validarVigencias([$encerrado, $vigente]);
    });

    $suite->adicionar('Substituição aceita o fim anterior adjacente ao início do novo documento', static function () use ($tipo, $documento, $novoId): void {
        $servico = new ServicoDocumentosCliente();
        $configuracao = $tipo();
        $anterior = $documento($configuracao, fim: '2026-04-01T00:00:00Z');
        $novo = $documento($configuracao, inicio: '2026-03-31T21:00:00-03:00', id: $novoId);

        [$encerrado, $vigente] = $servico->substituir($anterior, $novo);

        igual($anterior->id(), $encerrado->id());
        igual($anterior->fimEm()?->getTimestamp(), $encerrado->fimEm()?->getTimestamp());
        igual($novo, $vigente);
        $servico->validarVigencias([$encerrado, $vigente]);
    });

    $suite->adicionar('Substituição recusa documento já encerrado e preserva seu fim', static function () use ($tipo, $documento, $novoId): void {
        $servico = new ServicoDocumentosCliente();
        $configuracao = $tipo();
        $anterior = $documento($configuracao, fim: '2026-02-01T00:00:00Z');
        $novo = $documento($configuracao, inicio: '2026-04-01T00:00:00Z', id: $novoId);

        $erro = lanca(InvalidArgumentException::class, static fn () => $servico->substituir($anterior, $novo));

        verdadeiro(str_contains($erro->getMessage(), 'vigente'));
        igual('2026-02-01', $anterior->fimEm()?->format('Y-m-d'));
    });

    $suite->adicionar('Substituição rejeita mudança de contratante, Cliente ou tipo', static function () use ($tipo, $documento, $novoId): void {
        $servico = new ServicoDocumentosCliente();
        $anterior = $documento($tipo());
        $outroContratante = '10000000-0000-4000-8000-000000000002';
        $outroCliente = '20000000-0000-4000-8000-000000000002';
        $outroTipo = $tipo(id: '30000000-0000-4000-8000-000000000002');
        $inicio = '2026-02-01T00:00:00Z';

        foreach ([
            $documento($tipo(contratante: $outroContratante), inicio: $inicio, id: $novoId, contratante: $outroContratante),
            $documento($tipo(), inicio: $inicio, id: $novoId, cliente: $outroCliente),
            $documento($outroTipo, inicio: $inicio, id: $novoId),
        ] as $novo) {
            lanca(InvalidArgumentException::class, static fn () => $servico->substituir($anterior, $novo));
        }
    });

    $suite->adicionar('Substituição exige outro identificador e início posterior', static function () use ($tipo, $documento, $novoId): void {
        $servico = new ServicoDocumentosCliente();
        $configuracao = $tipo();
        $anterior = $documento($configuracao);

        foreach ([
            $documento($configuracao, inicio: '2026-02-01T00:00:00Z'),
            $documento($configuracao, id: $novoId),
            $documento($configuracao, inicio: '2025-12-31T00:00:00Z', id: $novoId),
        ] as $novo) {
            lanca(InvalidArgumentException::class, static fn () => $servico->substituir($anterior, $novo));
        }
    });
};
