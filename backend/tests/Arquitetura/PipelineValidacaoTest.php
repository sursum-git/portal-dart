<?php

declare(strict_types=1);

namespace Testes\Arquitetura;

use PHPUnit\Framework\TestCase;

final class PipelineValidacaoTest extends TestCase
{
    public function testPipelineExecutaValidacaoIntegradaSuiteCentralEPublicaJUnit(): void
    {
        $raiz = dirname(__DIR__, 3);
        $workflow = (string) file_get_contents($raiz . '/.github/workflows/validacao.yml');
        $caminhoValidacao = $raiz . '/scripts/validar-cliente-bloco-a.ps1';
        self::assertFileExists($caminhoValidacao);
        $validacao = (string) file_get_contents($caminhoValidacao);

        self::assertStringContainsString('./scripts/validar-cliente-bloco-a.ps1', $workflow);
        self::assertStringContainsString("executar-suite-testes.ps1", $validacao);
        self::assertStringContainsString('preparar-smoke-cliente.php', $validacao);
        self::assertStringContainsString('/api/diagnostico', $validacao);
        self::assertStringContainsString('/api/clientes', $validacao);
        self::assertStringContainsString('pull_request:', $workflow);
        self::assertStringContainsString('branches: [main]', $workflow);
        self::assertMatchesRegularExpression(
            '~uses: actions/upload-artifact@v4\s+if: always\(\)\s+with:\s+name: \S+\s+path: outputs/testes/\*\.xml~',
            $workflow,
        );
        self::assertStringContainsString('mikepenz/action-junit-report@', $workflow);
        self::assertStringContainsString('report_paths: outputs/testes/*.xml', $workflow);
    }

    public function testSuiteCentralDescobreProjetosEContratosSemListaFixa(): void
    {
        $caminho = dirname(__DIR__, 3) . '/scripts/executar-suite-testes.ps1';
        self::assertFileExists($caminho);
        $script = (string) file_get_contents($caminho);
        self::assertStringContainsString('tests/executar_regressao.php', $script);
        self::assertStringContainsString('vendor/bin/phpunit', $script);
        self::assertStringContainsString('Get-ChildItem -LiteralPath frontend -Recurse -File -Filter pubspec.yaml', $script);
        self::assertStringContainsString("flutter @('analyze')", $script);
        self::assertStringContainsString('flutter test --machine', $script);
        self::assertStringContainsString('Get-ChildItem -LiteralPath contratos/openapi -Recurse -File', $script);
        self::assertStringContainsString("@('.yaml', '.yml')", $script);
        self::assertStringContainsString("'@redocly/cli@latest', 'lint') + \$contratos.FullName", $script);
    }

    public function testInicializadorLocalVerificaCapacidadesDoCore(): void
    {
        $script = (string) file_get_contents(__DIR__ . '/../../../scripts/iniciar-ambiente-local.ps1');
        self::assertStringContainsString('tests/executar_core.php', $script);
        self::assertStringContainsString('/api/core/capacidades', $script);
    }
}
