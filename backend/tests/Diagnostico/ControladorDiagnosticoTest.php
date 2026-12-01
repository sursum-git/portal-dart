<?php

declare(strict_types=1);

namespace Testes\Diagnostico;

use PHPUnit\Framework\TestCase;
use Portal\Core\Diagnostico\ControladorDiagnostico;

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

final class ControladorDiagnosticoTest extends TestCase
{
    public function testDisponibilizaControladorDeDiagnostico(): void
    {
        self::assertTrue(class_exists('Portal\\Core\\Diagnostico\\ControladorDiagnostico'));
    }

    public function testRetornaDiagnosticoSemDadosSensiveis(): void
    {
        $controlador = new ControladorDiagnostico('versao-teste');

        $resposta = $controlador->consultar('550e8400-e29b-41d4-a716-446655440000');

        self::assertSame('ok', $resposta['situacao']);
        self::assertSame('versao-teste', $resposta['versaoAplicacao']);
        self::assertSame('550e8400-e29b-41d4-a716-446655440000', $resposta['correlacao']);
        self::assertArrayNotHasKey('segredo', $resposta);
        self::assertArrayNotHasKey('senhaBanco', $resposta);
    }
}
