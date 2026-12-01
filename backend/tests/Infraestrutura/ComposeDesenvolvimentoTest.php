<?php

declare(strict_types=1);

namespace Testes\Infraestrutura;

use PHPUnit\Framework\TestCase;

final class ComposeDesenvolvimentoTest extends TestCase
{
    public function testMontaCodigoDoBackendNoContainerLocal(): void
    {
        $compose = (string) file_get_contents(__DIR__ . '/../../../docker-compose.yml');

        self::assertStringContainsString('./backend:/aplicacao', $compose);
    }
}
