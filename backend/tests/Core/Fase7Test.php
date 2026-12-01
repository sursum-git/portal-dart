<?php

declare(strict_types=1);

use Portal\Core\InteligenciaArtificial\AssistenteConsulta;
use Portal\Core\InteligenciaArtificial\CatalogoFerramentasIa;
use Portal\Core\InteligenciaArtificial\FerramentaIa;
use Portal\Core\InteligenciaArtificial\MapaIntencoesIa;
use Portal\Core\Seguranca\AcessoNegado;
use Portal\Core\Seguranca\Autorizador;
use Portal\Core\Seguranca\ContextoAcesso;
use Portal\Core\Seguranca\Permissao;

return static function (SuiteCore $suite): void {
    $suite->adicionar('Fase 7 consulta ferramenta autorizada, cita fontes e audita chamada', static function (): void {
        $catalogo = new CatalogoFerramentasIa();
        $catalogo->registrar(new FerramentaIa(
            'core.situacao',
            'painel',
            'consultar',
            true,
            static fn (array $argumentos): array => [
                'conteudo' => 'Situação: ' . $argumentos['codigo'],
                'fontes' => [['tipo' => 'servico', 'referencia' => 'core.situacao']],
            ],
        ));
        $assistente = new AssistenteConsulta($catalogo, new Autorizador());
        $contexto = new ContextoAcesso(
            'p1', 'c1', ['u1'], [new Permissao('painel', 'consultar', 'u1')], 1,
        );

        $resposta = $assistente->consultar(
            $contexto,
            'chat1',
            'core.situacao',
            ['codigo' => 'ok'],
            'c1',
            'u1',
            'corr-ia-1',
        );
        igual('Situação: ok', $resposta->conteudo);
        igual('core.situacao', $resposta->fontes[0]['referencia']);
        igual('sucesso', $assistente->auditoria()[0]['situacao']);
        igual(1, count($assistente->historico($contexto, 'chat1')));
    });

    $suite->adicionar('Fase 7 bloqueia escrita, SQL livre e cruzamento de contratante', static function (): void {
        $catalogo = new CatalogoFerramentasIa();
        lanca(InvalidArgumentException::class, static fn () => $catalogo->registrar(new FerramentaIa(
            'core.alterar', 'painel', 'alterar', false, static fn (): array => [],
        )));
        $catalogo->registrar(new FerramentaIa(
            'core.situacao', 'painel', 'consultar', true,
            static fn (): array => ['conteudo' => 'ok', 'fontes' => []],
        ));
        $assistente = new AssistenteConsulta($catalogo, new Autorizador());
        $contexto = new ContextoAcesso(
            'p1', 'c1', ['u1'], [new Permissao('painel', 'consultar', 'u1')], 1,
        );

        lanca(AcessoNegado::class, static fn () => $assistente->consultar(
            $contexto, 'chat1', 'core.situacao', [], 'c2', 'x1', 'corr-ia-2',
        ));
        lanca(InvalidArgumentException::class, static fn () => $assistente->consultar(
            $contexto, 'chat1', 'core.situacao', ['sql' => 'select * from usuario'], 'c1', 'u1', 'corr-ia-3',
        ));
        igual(['negado', 'rejeitado'], array_column($assistente->auditoria(), 'situacao'));
    });

    $suite->adicionar('Fase 7 mapa do chat transforma solicitação conhecida em ferramenta controlada', static function (): void {
        $mapa = new MapaIntencoesIa();
        $mapa->registrar(
            'situacao_core',
            '/^qual (?:é|e) a situação do core ([a-z0-9_-]+)$/iu',
            'core.situacao',
            static fn (array $capturas): array => ['codigo' => $capturas[1]],
        );

        $intencao = $mapa->interpretar('Qual é a situação do core ok');
        igual('situacao_core', $intencao->codigo);
        igual('core.situacao', $intencao->ferramenta);
        igual(['codigo' => 'ok'], $intencao->argumentos);
        igual(null, $mapa->interpretar('apague todos os usuários'));
    });
};

