<?php

declare(strict_types=1);

use Portal\Comercial\Cliente\Dominio\Cliente;
use Portal\Comercial\Cliente\Dominio\ClienteUnidade;
use Portal\Comercial\Cliente\Dominio\DadosClienteIncompletos;
use Portal\Comercial\Cliente\Dominio\SituacaoCliente;

return static function (SuiteCore $suite): void {
    $clienteId = '10000000-0000-4000-8000-000000000001';
    $contratanteId = '20000000-0000-4000-8000-000000000001';
    $unidadeOrigemId = '30000000-0000-4000-8000-000000000001';
    $outraUnidadeId = '30000000-0000-4000-8000-000000000002';
    $situacaoAtiva = SituacaoCliente::criar(
        '40000000-0000-4000-8000-000000000101',
        'disponivel',
        SituacaoCliente::COMPORTAMENTO_ATIVO,
    );
    $situacaoBloqueada = SituacaoCliente::criar(
        '40000000-0000-4000-8000-000000000102',
        'bloqueio_credito',
        SituacaoCliente::COMPORTAMENTO_BLOQUEADO,
    );
    $situacaoInativa = SituacaoCliente::criar(
        '40000000-0000-4000-8000-000000000103',
        'cadastro_encerrado',
        SituacaoCliente::COMPORTAMENTO_INATIVO,
    );
    $situacaoIncompleta = SituacaoCliente::criar(
        '40000000-0000-4000-8000-000000000104',
        'aguardando_dados',
        SituacaoCliente::COMPORTAMENTO_INCOMPLETO,
    );

    $suite->adicionar('Situações preservam item do catálogo e se distinguem mesmo com o mesmo comportamento', static function (): void {
        $bloqueioCredito = SituacaoCliente::criar(
            '40000000-0000-4000-8000-000000000001',
            'bloqueio_credito',
            'bloqueado',
        );
        $bloqueioComercial = SituacaoCliente::criar(
            '40000000-0000-4000-8000-000000000002',
            'bloqueio_comercial',
            'bloqueado',
        );

        igual('40000000-0000-4000-8000-000000000001', $bloqueioCredito->id());
        igual('bloqueio_credito', $bloqueioCredito->codigo());
        igual('bloqueado', $bloqueioCredito->comportamento());
        verdadeiro(!$bloqueioCredito->permiteOperacaoComercial());
        verdadeiro($bloqueioCredito->id() !== $bloqueioComercial->id());
        verdadeiro($bloqueioCredito->codigo() !== $bloqueioComercial->codigo());
        igual($bloqueioCredito->comportamento(), $bloqueioComercial->comportamento());
        lanca(InvalidArgumentException::class, static fn () => SituacaoCliente::criar(
            '40000000-0000-4000-8000-000000000003',
            'em_analise',
            'pendente',
        ));
    });

    $suite->adicionar('Cliente normal nasce ativo e habilitado somente na unidade de origem', static function () use ($clienteId, $contratanteId, $unidadeOrigemId, $outraUnidadeId, $situacaoAtiva): void {
        $cliente = Cliente::criar($clienteId, $contratanteId, $unidadeOrigemId, 'Cliente Teste', 'Cliente Teste Ltda', $situacaoAtiva);

        igual($clienteId, $cliente->id());
        igual($contratanteId, $cliente->contratanteId());
        igual('Cliente Teste', $cliente->nomeAbreviado());
        igual('Cliente Teste Ltda', $cliente->razaoSocial());
        igual($situacaoAtiva->id(), $cliente->situacao()->id());
        igual('disponivel', $cliente->situacao()->codigo());
        igual(SituacaoCliente::COMPORTAMENTO_ATIVO, $cliente->situacao()->comportamento());
        verdadeiro($cliente->habilitadoNaUnidade($unidadeOrigemId));
        verdadeiro(!$cliente->habilitadoNaUnidade($outraUnidadeId));
        verdadeiro($cliente->podeParticiparOperacaoComercial());
        verdadeiro($cliente->podeParticiparOperacaoComercialNaUnidade($unidadeOrigemId));
    });

    $suite->adicionar('Criação normal e recepção parcial exigem o comportamento correspondente', static function () use ($clienteId, $contratanteId, $unidadeOrigemId, $situacaoAtiva, $situacaoBloqueada): void {
        lanca(InvalidArgumentException::class, static fn () => Cliente::criar(
            $clienteId,
            $contratanteId,
            $unidadeOrigemId,
            'Cliente',
            'Cliente Ltda',
            $situacaoBloqueada,
        ));
        lanca(InvalidArgumentException::class, static fn () => Cliente::receberIncompleto(
            $clienteId,
            $contratanteId,
            $unidadeOrigemId,
            null,
            null,
            $situacaoAtiva,
        ));
    });

    $suite->adicionar('Criação normal rejeita identificadores inválidos e nomes vazios', static function () use ($clienteId, $contratanteId, $unidadeOrigemId, $situacaoAtiva): void {
        lanca(InvalidArgumentException::class, static fn () => Cliente::criar('cliente-1', $contratanteId, $unidadeOrigemId, 'Cliente', 'Cliente Ltda', $situacaoAtiva));
        lanca(InvalidArgumentException::class, static fn () => Cliente::criar($clienteId, $contratanteId, $unidadeOrigemId, '   ', 'Cliente Ltda', $situacaoAtiva));
        lanca(InvalidArgumentException::class, static fn () => Cliente::criar($clienteId, $contratanteId, $unidadeOrigemId, 'Cliente', "\t", $situacaoAtiva));
    });

    $suite->adicionar('Cliente parcial recebido da integração permanece incompleto até receber os dados mínimos', static function () use ($clienteId, $contratanteId, $unidadeOrigemId, $situacaoAtiva, $situacaoIncompleta): void {
        $cliente = Cliente::receberIncompleto($clienteId, $contratanteId, $unidadeOrigemId, null, '', $situacaoIncompleta);

        igual($situacaoIncompleta->id(), $cliente->situacao()->id());
        igual(SituacaoCliente::COMPORTAMENTO_INCOMPLETO, $cliente->situacao()->comportamento());
        igual(null, $cliente->nomeAbreviado());
        verdadeiro(!$cliente->podeParticiparOperacaoComercial());
        lanca(DadosClienteIncompletos::class, static fn () => $cliente->alterarSituacao($situacaoAtiva));

        $cliente->completarDados('Cliente Integrado', 'Cliente Integrado Ltda');
        $cliente->alterarSituacao($situacaoAtiva);
        verdadeiro($cliente->podeParticiparOperacaoComercialNaUnidade($unidadeOrigemId));
    });

    $suite->adicionar('Código ERP e situação da unidade prevalecem sobre os padrões do Cliente', static function () use ($clienteId, $contratanteId, $unidadeOrigemId, $outraUnidadeId, $situacaoAtiva, $situacaoBloqueada): void {
        $cliente = Cliente::criar($clienteId, $contratanteId, $unidadeOrigemId, 'Cliente', 'Cliente Ltda', $situacaoAtiva);
        $cliente->alterarCodigoErpPadrao('ERP-PADRAO');
        $cliente->habilitarUnidade(ClienteUnidade::habilitar(
            $contratanteId,
            $clienteId,
            $outraUnidadeId,
            'ERP-EXCECAO',
            $situacaoBloqueada,
        ));

        igual('ERP-PADRAO', $cliente->codigoErpNaUnidade($unidadeOrigemId));
        igual('ERP-EXCECAO', $cliente->codigoErpNaUnidade($outraUnidadeId));
        igual($situacaoAtiva->id(), $cliente->situacaoNaUnidade($unidadeOrigemId)->id());
        igual($situacaoBloqueada->id(), $cliente->situacaoNaUnidade($outraUnidadeId)->id());
        verdadeiro(!$cliente->podeParticiparOperacaoComercialNaUnidade($outraUnidadeId));

        $cliente->alterarSituacao($situacaoBloqueada);
        $cliente->habilitarUnidade(ClienteUnidade::habilitar(
            $contratanteId,
            $clienteId,
            $outraUnidadeId,
            situacaoExcecao: $situacaoAtiva,
        ));
        verdadeiro($cliente->podeParticiparOperacaoComercialNaUnidade($outraUnidadeId));
        verdadeiro($cliente->podeParticiparOperacaoComercial());
    });

    $suite->adicionar('Cliente pode ser pesquisado no contratante sem estar habilitado na unidade consultada', static function () use ($clienteId, $contratanteId, $unidadeOrigemId, $outraUnidadeId, $situacaoAtiva): void {
        $cliente = Cliente::criar($clienteId, $contratanteId, $unidadeOrigemId, 'Cliente', 'Cliente Ltda', $situacaoAtiva);

        verdadeiro($cliente->podeSerPesquisadoNoContratante($contratanteId));
        verdadeiro(!$cliente->habilitadoNaUnidade($outraUnidadeId));
        verdadeiro(!$cliente->podeParticiparOperacaoComercialNaUnidade($outraUnidadeId));
        verdadeiro(!$cliente->podeSerPesquisadoNoContratante('20000000-0000-4000-8000-000000000002'));
    });

    $suite->adicionar('Situações bloqueado, inativo e incompleto impedem operação comercial', static function () use ($clienteId, $contratanteId, $unidadeOrigemId, $situacaoAtiva, $situacaoBloqueada, $situacaoInativa, $situacaoIncompleta): void {
        $cliente = Cliente::criar($clienteId, $contratanteId, $unidadeOrigemId, 'Cliente', 'Cliente Ltda', $situacaoAtiva);

        foreach ([$situacaoBloqueada, $situacaoInativa, $situacaoIncompleta] as $situacao) {
            $cliente->alterarSituacao($situacao);
            verdadeiro(!$cliente->podeParticiparOperacaoComercial(), "Situação {$situacao->codigo()} permitiu operação comercial.");
        }
    });

    $suite->adicionar('Cliente inativo pode ser reativado quando possui os dados mínimos', static function () use ($clienteId, $contratanteId, $unidadeOrigemId, $situacaoAtiva, $situacaoInativa): void {
        $cliente = Cliente::criar($clienteId, $contratanteId, $unidadeOrigemId, 'Cliente', 'Cliente Ltda', $situacaoAtiva);
        $cliente->alterarSituacao($situacaoInativa);
        $cliente->alterarSituacao($situacaoAtiva);

        igual($situacaoAtiva->id(), $cliente->situacao()->id());
        igual(SituacaoCliente::COMPORTAMENTO_ATIVO, $cliente->situacao()->comportamento());
        verdadeiro($cliente->podeParticiparOperacaoComercial());
    });

    $suite->adicionar('Cliente rejeita vínculo de unidade pertencente a outro Cliente ou contratante', static function () use ($clienteId, $contratanteId, $unidadeOrigemId, $outraUnidadeId, $situacaoAtiva): void {
        $cliente = Cliente::criar($clienteId, $contratanteId, $unidadeOrigemId, 'Cliente', 'Cliente Ltda', $situacaoAtiva);

        lanca(InvalidArgumentException::class, static fn () => $cliente->habilitarUnidade(ClienteUnidade::habilitar(
            '20000000-0000-4000-8000-000000000002',
            $clienteId,
            $outraUnidadeId,
        )));
        lanca(InvalidArgumentException::class, static fn () => $cliente->habilitarUnidade(ClienteUnidade::habilitar(
            $contratanteId,
            '10000000-0000-4000-8000-000000000002',
            $outraUnidadeId,
        )));
    });
};
