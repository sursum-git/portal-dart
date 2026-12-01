<?php

declare(strict_types=1);

namespace Testes\Infraestrutura;

use PHPUnit\Framework\TestCase;

final class ImagemBackendTest extends TestCase
{
    public function testInstalaBibliotecaDoPostgresAntesDaExtensaoPdo(): void
    {
        $dockerfile = (string) file_get_contents(__DIR__ . '/../../Dockerfile');

        self::assertStringContainsString('libpq-dev', $dockerfile);
        self::assertStringContainsString('docker-php-ext-install pdo_pgsql', $dockerfile);
    }
}
