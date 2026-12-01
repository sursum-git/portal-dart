<?php

declare(strict_types=1);

use Portal\Core\Processamento\CatalogoServicos;
use Portal\Core\Processamento\ServicoProcessamentoAssincrono;
use Portal\Core\Seguranca\AcessoNegado;
use Portal\Core\Seguranca\ContextoAcesso;

return static function (SuiteCore $suite): void {
    $suite->adicionar('Fase 3 submete comando idempotente e não duplica efeito', static function (): void {
        $efeitos = 0;
        $catalogo = new CatalogoServicos();
        $catalogo->registrar(
            'core.recalcular',
            static function (array $entrada) use (&$efeitos): array {
                $efeitos++;
                return ['resultado' => $entrada['valor'] * 2];
            },
            static fn (array $entrada): bool => isset($entrada['valor']) && is_int($entrada['valor']),
        );
        $servico = new ServicoProcessamentoAssincrono($catalogo, 'segredo-webhook-32-caracteres-minimo');
        $contexto = new ContextoAcesso('p1', 'c1', ['u1'], [], 1);

        $primeiro = $servico->submeter($contexto, 'core.recalcular', ['valor' => 4], 'idem-1', 'corr-1');
        $repetido = $servico->submeter($contexto, 'core.recalcular', ['valor' => 4], 'idem-1', 'corr-1');
        igual($primeiro->id, $repetido->id);

        $servico->processarAteEsvaziar();
        igual(1, $efeitos);
        $concluido = $servico->consultar($contexto, $primeiro->id);
        igual('concluido', $concluido->situacao);
        igual(8, $concluido->saida['resultado']);

        $outbox = $servico->eventosPendentes();
        igual('processamento.solicitado', $outbox[0]['tipo']);
        igual('processamento.concluido', $outbox[1]['tipo']);
    });

    $suite->adicionar('Fase 3 recupera falha transitória e assina webhook', static function (): void {
        $tentativas = 0;
        $catalogo = new CatalogoServicos();
        $catalogo->registrar('core.instavel', static function () use (&$tentativas): array {
            $tentativas++;
            if ($tentativas < 3) {
                throw new RuntimeException('falha transitória');
            }
            return ['ok' => true];
        });
        $servico = new ServicoProcessamentoAssincrono($catalogo, 'segredo-webhook-32-caracteres-minimo');
        $contexto = new ContextoAcesso('p1', 'c1', ['u1'], [], 1);
        $processamento = $servico->submeter(
            $contexto,
            'core.instavel',
            [],
            'idem-2',
            'corr-2',
            'https://integracao.exemplo/webhook',
        );

        $servico->processarAteEsvaziar();
        igual(3, $tentativas);
        $concluido = $servico->consultar($contexto, $processamento->id);
        igual('concluido', $concluido->situacao);
        igual(3, $concluido->tentativas);
        igual(100, $concluido->progresso);

        $webhooks = $servico->webhooksPendentes();
        igual(1, count($webhooks));
        verdadeiro($servico->validarAssinaturaWebhook($webhooks[0]['corpo'], $webhooks[0]['assinatura']));
        verdadeiro(!$servico->validarAssinaturaWebhook($webhooks[0]['corpo'] . 'x', $webhooks[0]['assinatura']));

        $outro = new ContextoAcesso('p2', 'c2', ['x1'], [], 1);
        lanca(AcessoNegado::class, static fn () => $servico->consultar($outro, $processamento->id));
    });
};

