<?php

declare(strict_types=1);

namespace Testes\IdentidadeVisual;

use PDO;
use PHPUnit\Framework\TestCase;
use Portal\Core\IdentidadeVisual\RepositorioTemaVisualPdo;
use Portal\Core\IdentidadeVisual\VersaoTemaVisual;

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

final class RepositorioTemaVisualPdoTest extends TestCase
{
    public function testPersisteEConsultaVersaoPublicada(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec(
            'CREATE TABLE versao_tema_visual (
                codigo_tema TEXT NOT NULL,
                numero INTEGER NOT NULL,
                tokens TEXT NOT NULL,
                origem_reversao INTEGER NULL,
                PRIMARY KEY (codigo_tema, numero)
            )',
        );
        $repositorio = new RepositorioTemaVisualPdo($pdo);
        $versao = new VersaoTemaVisual('portal-principal', 1, $this->tokens());

        $repositorio->salvar($versao);

        self::assertSame(2, $repositorio->proximoNumero('portal-principal'));
        self::assertEquals($versao, $repositorio->buscar('portal-principal', 1));
        self::assertEquals($versao, $repositorio->consultarPublicado('portal-principal'));
    }

    /** @return array<string, int|float|string> */
    private function tokens(): array
    {
        return [
            'primaria' => '#0057B8',
            'superficie' => '#FFFFFF',
            'textoPrimario' => '#172033',
            'acaoPerigosa' => '#B3261E',
            'raioPequeno' => 6,
            'raioMedio' => 14,
            'espacamentoPequeno' => 8,
            'espacamentoMedio' => 16,
            'elevacaoCartao' => 1,
        ];
    }
}
