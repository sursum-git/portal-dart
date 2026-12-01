<?php

declare(strict_types=1);

namespace Testes\Arquitetura;

use PHPUnit\Framework\TestCase;

final class EstruturaProjetoTest extends TestCase
{
    public function testPossuiDiretoriosEstruturaisDoMonorepo(): void
    {
        $raiz = dirname(__DIR__, 3);

        self::assertDirectoryExists($raiz . '/backend');
        self::assertDirectoryExists($raiz . '/frontend');
        self::assertDirectoryExists($raiz . '/contratos/openapi');
        self::assertDirectoryExists($raiz . '/docs/migracao');
    }
}
