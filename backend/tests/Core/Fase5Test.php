<?php

declare(strict_types=1);

use Portal\Core\Parametros\CatalogoListas;
use Portal\Core\Parametros\EmpateRegraParametro;
use Portal\Core\Parametros\MotorParametros;
use Portal\Core\Parametros\RegraParametro;
use Portal\Core\Parametros\ServicoInterfaceDeclarativa;

return static function (SuiteCore $suite): void {
    $suite->adicionar('Fase 5 resolve prioridade, vigência, todos e dependências', static function (): void {
        $motor = new MotorParametros();
        $motor->adicionar(new RegraParametro(
            'r1', 'c1', 'percentual_exemplo', ['pais' => '*'], 10, 5.0,
            new DateTimeImmutable('2026-01-01'), null,
        ));
        $motor->adicionar(new RegraParametro(
            'r2', 'c1', 'percentual_exemplo', ['pais' => 'BR', 'estado' => 'CE'], 20, 8.5,
            new DateTimeImmutable('2026-06-01'), new DateTimeImmutable('2026-12-31 23:59:59'),
        ));

        $resultado = $motor->resolver(
            'c1',
            'percentual_exemplo',
            ['pais' => 'BR', 'estado' => 'CE'],
            new DateTimeImmutable('2026-11-29'),
        );
        igual('r2', $resultado->regraId);
        igual(8.5, $resultado->saida);
        igual(['r2', 'r1'], array_column($resultado->explicacao, 'regra'));

        $foraVigencia = $motor->resolver(
            'c1', 'percentual_exemplo', ['pais' => 'BR', 'estado' => 'CE'], new DateTimeImmutable('2027-01-01'),
        );
        igual('r1', $foraVigencia->regraId);

        $listas = new CatalogoListas();
        $listas->definir('c1', 'estado', [
            ['valor' => 'CE', 'rotulo' => 'Ceará', 'dependencias' => ['pais' => 'BR']],
            ['valor' => 'SP', 'rotulo' => 'São Paulo', 'dependencias' => ['pais' => 'BR']],
            ['valor' => 'FL', 'rotulo' => 'Flórida', 'dependencias' => ['pais' => 'US']],
        ]);
        igual(['CE', 'SP'], array_column($listas->opcoes('c1', 'estado', ['pais' => 'BR']), 'valor'));
    });

    $suite->adicionar('Fase 5 detecta empate de regras em vez de escolher silenciosamente', static function (): void {
        $motor = new MotorParametros();
        foreach (['r1', 'r2'] as $id) {
            $motor->adicionar(new RegraParametro(
                $id, 'c1', 'limite', ['tipo' => 'A'], 10, $id,
                new DateTimeImmutable('2026-01-01'), null,
            ));
        }

        lanca(EmpateRegraParametro::class, static fn () => $motor->resolver(
            'c1', 'limite', ['tipo' => 'A'], new DateTimeImmutable('2026-11-29'),
        ));
    });

    $suite->adicionar('Fase 5 publica e reverte interface declarativa sem código remoto', static function (): void {
        $servico = new ServicoInterfaceDeclarativa();
        $v1 = $servico->publicar('c1', 'formulario_core', [
            'titulo' => 'Configuração',
            'componentes' => [
                ['tipo' => 'texto', 'campo' => 'nome', 'rotulo' => 'Nome'],
                ['tipo' => 'selecao', 'campo' => 'situacao', 'lista' => 'situacoes'],
            ],
        ]);
        $v2 = $servico->publicar('c1', 'formulario_core', [
            'titulo' => 'Configuração atualizada',
            'componentes' => [['tipo' => 'numero', 'campo' => 'limite', 'rotulo' => 'Limite']],
        ]);
        igual(1, $v1->numero);
        igual(2, $v2->numero);

        $v3 = $servico->reverter('c1', 'formulario_core', 1);
        igual(3, $v3->numero);
        igual('Configuração', $v3->configuracao['titulo']);

        lanca(InvalidArgumentException::class, static fn () => $servico->publicar('c1', 'inseguro', [
            'titulo' => 'Não permitido',
            'componentes' => [['tipo' => 'script', 'codigo' => 'alert(1)']],
        ]));
    });
};

