<?php

declare(strict_types=1);

use Portal\Core\Seguranca\AcessoNegado;
use Portal\Core\Seguranca\ContextoAcesso;
use Portal\Core\Sincronizacao\OperacaoOffline;
use Portal\Core\Sincronizacao\ServicoSincronizacao;

return static function (SuiteCore $suite): void {
    $suite->adicionar('Fase 4 aplica operação offline uma vez e devolve delta', static function (): void {
        $servico = new ServicoSincronizacao();
        $contexto = new ContextoAcesso('p1', 'c1', ['u1'], [], 1);
        $inicial = $servico->definirRegistro('c1', 'configuracao_core', 'cfg1', ['valor' => 10], ['p1']);
        igual(1, $inicial->versao);

        $carga = $servico->delta($contexto, 0);
        igual(1, count($carga->alteracoes));
        igual(1, $carga->cursor);

        $operacao = new OperacaoOffline(
            'op-1',
            'c1',
            'p1',
            'configuracao_core',
            'cfg1',
            'alterar',
            1,
            ['valor' => 20],
        );
        $primeiro = $servico->receber($contexto, $operacao);
        $repetido = $servico->receber($contexto, $operacao);
        igual('aplicada', $primeiro->situacao);
        igual($primeiro->versaoServidor, $repetido->versaoServidor);
        igual(2, $servico->obter('c1', 'configuracao_core', 'cfg1')->versao);

        $delta = $servico->delta($contexto, 1);
        igual(2, $delta->cursor);
        igual(20, $delta->alteracoes[0]->dados['valor']);
    });

    $suite->adicionar('Fase 4 informa conflito e propaga revogação sem vazar contratante', static function (): void {
        $servico = new ServicoSincronizacao();
        $contexto = new ContextoAcesso('p1', 'c1', ['u1'], [], 1);
        $servico->definirRegistro('c1', 'configuracao_core', 'cfg1', ['valor' => 10], ['p1']);
        $servico->definirRegistro('c1', 'configuracao_core', 'cfg1', ['valor' => 30], ['p1']);

        $conflito = $servico->receber($contexto, new OperacaoOffline(
            'op-2',
            'c1',
            'p1',
            'configuracao_core',
            'cfg1',
            'alterar',
            1,
            ['valor' => 20],
        ));
        igual('conflito', $conflito->situacao);
        igual(2, $conflito->versaoServidor);
        igual(30, $conflito->dadosServidor['valor']);

        $cursorAntes = $servico->delta($contexto, 0)->cursor;
        $servico->revogarAcesso('c1', 'p1', 'configuracao_core', 'cfg1');
        $revogacao = $servico->delta($contexto, $cursorAntes);
        igual(1, count($revogacao->alteracoes));
        verdadeiro($revogacao->alteracoes[0]->excluido);

        $outro = new ContextoAcesso('p2', 'c2', ['x1'], [], 1);
        lanca(AcessoNegado::class, static fn () => $servico->receber($outro, new OperacaoOffline(
            'op-3', 'c1', 'p1', 'configuracao_core', 'cfg1', 'alterar', 2, ['valor' => 99],
        )));
    });
};

