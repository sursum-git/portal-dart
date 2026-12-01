<?php

declare(strict_types=1);

namespace Testes\Observabilidade;

use PHPUnit\Framework\TestCase;
use Portal\Core\Observabilidade\GeradorCorrelacao;
use Portal\Core\Observabilidade\MiddlewareCorrelacao;

spl_autoload_register(static function (string $classe): void {
    $prefixo = 'Portal\\';

    if (!str_starts_with($classe, $prefixo)) {
        return;
    }

    $caminho = __DIR__ . '/../../src/' . str_replace('\\', '/', substr($classe, strlen($prefixo))) . '.php';

    if (is_file($caminho)) {
        require_once $caminho;
    }
});

final class MiddlewareCorrelacaoTest extends TestCase
{
    public function testPreservaCorrelacaoValidaDoCliente(): void
    {
        $eventos = [];
        $middleware = new MiddlewareCorrelacao(new GeradorCorrelacao());

        $resposta = $middleware->processar(
            '550e8400-e29b-41d4-a716-446655440000',
            static fn (string $correlacao): array => ['correlacao' => $correlacao],
            static function (array $evento) use (&$eventos): void {
                $eventos[] = $evento;
            },
        );

        self::assertSame('550e8400-e29b-41d4-a716-446655440000', $resposta['cabecalhos']['X-Correlacao']);
        self::assertSame('550e8400-e29b-41d4-a716-446655440000', $resposta['corpo']['correlacao']);
        self::assertSame('550e8400-e29b-41d4-a716-446655440000', $eventos[0]['correlacao']);
    }

    public function testGeraNovaCorrelacaoEmCadaRequisicaoSemCabecalho(): void
    {
        $middleware = new MiddlewareCorrelacao(new GeradorCorrelacao());
        $proxima = static fn (string $correlacao): array => ['correlacao' => $correlacao];
        $registrar = static function (array $evento): void {};

        $primeira = $middleware->processar(null, $proxima, $registrar);
        $segunda = $middleware->processar(null, $proxima, $registrar);

        self::assertNotSame($primeira['cabecalhos']['X-Correlacao'], $segunda['cabecalhos']['X-Correlacao']);
        self::assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            $primeira['cabecalhos']['X-Correlacao'],
        );
    }
}
