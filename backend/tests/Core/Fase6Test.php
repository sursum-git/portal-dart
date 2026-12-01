<?php

declare(strict_types=1);

use Portal\Core\Comunicacao\CanalNotificacaoEmMemoria;
use Portal\Core\Comunicacao\CentralComunicacao;
use Portal\Core\Comunicacao\RepositorioDocumentos;
use Portal\Core\Comunicacao\ServicoAlertas;
use Portal\Core\Comunicacao\ServicoAprovacoes;
use Portal\Core\Seguranca\AcessoNegado;
use Portal\Core\Seguranca\ContextoAcesso;

return static function (SuiteCore $suite): void {
    $suite->adicionar('Fase 6 restringe conversas, comunicados e documentos ao público autorizado', static function (): void {
        $central = new CentralComunicacao();
        $vendas = new ContextoAcesso('p1', 'c1', ['u1'], [], 1);
        $financeiro = new ContextoAcesso('p2', 'c1', ['u1'], [], 1);
        $outroContratante = new ContextoAcesso('p3', 'c2', ['x1'], [], 1);

        $central->criarConversa($vendas, 'conv1', ['vendas'], []);
        $mensagem = $central->enviar($vendas, ['vendas'], 'conv1', 'Pedido de apoio');
        igual('p1', $mensagem->autorId);
        lanca(AcessoNegado::class, static fn () => $central->enviar($financeiro, ['financeiro'], 'conv1', 'Não permitido'));
        lanca(AcessoNegado::class, static fn () => $central->enviar($outroContratante, ['vendas'], 'conv1', 'Não permitido'));

        $central->publicarComunicado(
            $vendas,
            'com1',
            'Atualização do portal',
            ['vendas'],
            new DateTimeImmutable('2026-11-01'),
            new DateTimeImmutable('2026-12-31'),
        );
        igual(1, count($central->comunicadosPara($vendas, ['vendas'], new DateTimeImmutable('2026-11-29'))));
        igual(0, count($central->comunicadosPara($financeiro, ['financeiro'], new DateTimeImmutable('2026-11-29'))));
        $central->marcarComunicadoLido($vendas, ['vendas'], 'com1');
        verdadeiro($central->foiLido('c1', 'com1', 'p1'));
        lanca(AcessoNegado::class, static fn () => $central->marcarComunicadoLido(
            $financeiro,
            ['financeiro'],
            'com1',
        ));

        $documentos = new RepositorioDocumentos();
        $documentos->adicionar($vendas, 'doc1', 'contrato.pdf', 'arquivos/c1/doc1', hash('sha256', 'conteudo'), ['vendas'], []);
        igual('contrato.pdf', $documentos->obter($vendas, ['vendas'], 'doc1')->nome);
        lanca(AcessoNegado::class, static fn () => $documentos->obter($financeiro, ['financeiro'], 'doc1'));
    });

    $suite->adicionar('Fase 6 vincula aprovação à versão correta', static function (): void {
        $servico = new ServicoAprovacoes();
        $solicitacao = $servico->solicitar('c1', 'sol1', 'configuracao_core', 'cfg1', 2, ['p2']);
        igual('pendente', $solicitacao->situacao);

        lanca(InvalidArgumentException::class, static fn () => $servico->decidir('c1', 'sol1', 'p2', 1, true, 'versão errada'));
        $aprovada = $servico->decidir('c1', 'sol1', 'p2', 2, true, 'de acordo');
        igual('aprovada', $aprovada->situacao);

        $outra = $servico->solicitar('c2', 'sol1', 'configuracao_core', 'cfg1', 1, ['p3']);
        igual('c2', $outra->contratanteId);
    });

    $suite->adicionar('Fase 6 envia alerta pelos canais configurados conforme criticidade', static function (): void {
        $email = new CanalNotificacaoEmMemoria('email');
        $telegram = new CanalNotificacaoEmMemoria('telegram');
        $alertas = new ServicoAlertas([$email, $telegram]);
        $alertas->configurar('c1', 'critica', ['email', 'telegram']);
        $alertas->configurar('c1', 'alta', ['email']);

        $alertas->emitir('c1', 'critica', 'Banco indisponível', 'corr-critica');
        $alertas->emitir('c1', 'alta', 'Fila atrasada', 'corr-alta');
        igual(2, count($email->entregas));
        igual(1, count($telegram->entregas));
        igual('corr-critica', $telegram->entregas[0]['correlacao']);
    });
};

