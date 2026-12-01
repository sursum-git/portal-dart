<?php

declare(strict_types=1);

namespace Testes\Diagnostico;

use PHPUnit\Framework\TestCase;
use Portal\Core\Diagnostico\IdentificadorCorrelacao;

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

final class IdentificadorCorrelacaoTest extends TestCase
{
    public function testPreservaIdentificadorValidoRecebidoDoCliente(): void
    {
        $identificador = new IdentificadorCorrelacao();

        self::assertSame(
            '550e8400-e29b-41d4-a716-446655440000',
            $identificador->resolver('550e8400-e29b-41d4-a716-446655440000'),
        );
    }

    public function testGeraIdentificadorQuandoClienteNaoInformaUmValido(): void
    {
        $identificador = new IdentificadorCorrelacao();

        self::assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            $identificador->resolver('nao-e-uuid'),
        );
    }
}
