<?php

declare(strict_types=1);

namespace Testes\Arquitetura;

use PHPUnit\Framework\TestCase;

final class PipelineValidacaoTest extends TestCase
{
    public function testPipelineExecutaValidacoesPhpFlutterEOpenapi(): void
    {
        $workflow = (string) file_get_contents(__DIR__ . '/../../../.github/workflows/validacao.yml');

        self::assertStringContainsString('vendor/bin/phpunit', $workflow);
        self::assertStringContainsString('php tests/executar_core.php', $workflow);
        self::assertStringContainsString('flutter test', $workflow);
        self::assertStringContainsString('frontend/packages/sincronizacao_offline', $workflow);
        self::assertStringContainsString('@redocly/cli', $workflow);
        self::assertStringContainsString('core-capacidades.yaml', $workflow);
    }

    public function testInicializadorLocalVerificaCapacidadesDoCore(): void
    {
        $script = (string) file_get_contents(__DIR__ . '/../../../scripts/iniciar-ambiente-local.ps1');

        self::assertStringContainsString('tests/executar_core.php', $script);
        self::assertStringContainsString('/api/core/capacidades', $script);
    }
}
