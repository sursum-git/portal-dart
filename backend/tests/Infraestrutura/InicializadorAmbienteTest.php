<?php

declare(strict_types=1);

namespace Testes\Infraestrutura;

use PHPUnit\Framework\TestCase;

final class InicializadorAmbienteTest extends TestCase
{
    public function testInterrompeQuandoUmComandoDockerFalha(): void
    {
        $script = (string) file_get_contents(__DIR__ . '/../../../scripts/iniciar-ambiente-local.ps1');

        self::assertStringContainsString('$LASTEXITCODE -ne 0', $script);
    }
}
