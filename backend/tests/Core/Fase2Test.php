<?php

declare(strict_types=1);

use Portal\Core\Confiabilidade\ConflitoVersao;
use Portal\Core\Confiabilidade\SemaforoIndisponivel;
use Portal\Core\Confiabilidade\ServicoAlteracaoConfiavel;
use Portal\Core\Confiabilidade\ServicoSemaforo;
use Portal\Core\Seguranca\ContextoAcesso;

return static function (SuiteCore $suite): void {
    $suite->adicionar('Fase 2 audita antes/depois e rejeita versão obsoleta', static function (): void {
        $contexto = new ContextoAcesso('p1', 'c1', ['u1'], [], 1);
        $servico = new ServicoAlteracaoConfiavel(static fn (): string => '2026-11-29T12:00:00+00:00');
        $inicial = $servico->criar('c1', 'configuracao_core', 'cfg1', ['limite' => 10]);
        igual(1, $inicial->versao);

        $alterado = $servico->alterar(
            $contexto,
            'configuracao_core',
            'cfg1',
            1,
            static fn (array $dados): array => [...$dados, 'limite' => 20],
            'administracao-core',
            'corr-1',
        );

        igual(2, $alterado->versao);
        igual(20, $alterado->dados['limite']);
        $auditoria = $servico->auditoria('c1', 'configuracao_core', 'cfg1');
        igual(10, $auditoria[0]->antes['limite']);
        igual(20, $auditoria[0]->depois['limite']);
        igual('p1', $auditoria[0]->usuarioId);
        igual('corr-1', $auditoria[0]->correlacao);

        lanca(ConflitoVersao::class, static fn () => $servico->alterar(
            $contexto,
            'configuracao_core',
            'cfg1',
            1,
            static fn (array $dados): array => $dados,
            'administracao-core',
            'corr-2',
        ));
    });

    $suite->adicionar('Fase 2 reverte estado quando alteração falha', static function (): void {
        $contexto = new ContextoAcesso('p1', 'c1', ['u1'], [], 1);
        $servico = new ServicoAlteracaoConfiavel(static fn (): string => '2026-11-29T12:00:00+00:00');
        $servico->criar('c1', 'configuracao_core', 'cfg1', ['limite' => 10]);

        lanca(DomainException::class, static fn () => $servico->alterar(
            $contexto,
            'configuracao_core',
            'cfg1',
            1,
            static function (array $dados): array {
                throw new DomainException('falha prevista');
            },
            'administracao-core',
            'corr-3',
        ));

        igual(1, $servico->obter('c1', 'configuracao_core', 'cfg1')->versao);
        igual([], $servico->auditoria('c1', 'configuracao_core', 'cfg1'));
    });

    $suite->adicionar('Fase 2 semáforo expira, renova e protege outro usuário', static function (): void {
        $agora = 1000;
        $semaforo = new ServicoSemaforo(static function () use (&$agora): int {
            return $agora;
        });
        $primeiro = $semaforo->adquirir('c1', 'configuracao_core', 'cfg1', 'p1', 30);
        lanca(SemaforoIndisponivel::class, static fn () => $semaforo->adquirir('c1', 'configuracao_core', 'cfg1', 'p2', 30));

        $agora = 1010;
        $renovado = $semaforo->renovar($primeiro->token, 40);
        igual(1050, $renovado->expiraEm);

        $agora = 1051;
        $segundo = $semaforo->adquirir('c1', 'configuracao_core', 'cfg1', 'p2', 30);
        igual('p2', $segundo->usuarioId);
    });
};

