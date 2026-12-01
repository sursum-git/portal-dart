<?php

declare(strict_types=1);

namespace Testes\Infraestrutura;

use PHPUnit\Framework\TestCase;
use Portal\Core\Infraestrutura\ValidadorConfiguracaoAmbiente;
use RuntimeException;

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

final class ConfiguracaoAmbienteTest extends TestCase
{
    public function testDisponibilizaValidadorDeConfiguracaoAmbiente(): void
    {
        self::assertTrue(class_exists('Portal\\Core\\Infraestrutura\\ValidadorConfiguracaoAmbiente'));
    }

    public function testRejeitaSegredoAusenteEmAmbienteNaoLocal(): void
    {
        $validador = new ValidadorConfiguracaoAmbiente();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('APP_SECRET');

        $validador->validar([
            'AMBIENTE' => 'producao',
            'SENHA_BANCO' => 'senha-de-teste',
        ]);
    }
}
