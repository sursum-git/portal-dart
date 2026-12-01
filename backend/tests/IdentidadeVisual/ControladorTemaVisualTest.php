<?php

declare(strict_types=1);

namespace Testes\IdentidadeVisual;

use PHPUnit\Framework\TestCase;
use Portal\Core\IdentidadeVisual\ControladorTemaVisual;
use Portal\Core\IdentidadeVisual\RepositorioTemaVisualEmMemoria;
use Portal\Core\IdentidadeVisual\ServicoPublicacaoTemaVisual;
use Portal\Core\IdentidadeVisual\ValidadorTemaVisual;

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

final class ControladorTemaVisualTest extends TestCase
{
    public function testRetornaSomenteVersaoPublicadaETokens(): void
    {
        $repositorio = new RepositorioTemaVisualEmMemoria();
        $servico = new ServicoPublicacaoTemaVisual(new ValidadorTemaVisual(), $repositorio);
        $servico->publicar('portal-principal', $this->tokens());
        $controlador = new ControladorTemaVisual($servico);

        self::assertSame([
            'codigo' => 'portal-principal',
            'versao' => 1,
            'tokens' => $this->tokens(),
        ], $controlador->consultar('portal-principal'));
    }

    public function testRetornaNuloQuandoTemaNaoFoiPublicado(): void
    {
        $controlador = new ControladorTemaVisual(
            new ServicoPublicacaoTemaVisual(new ValidadorTemaVisual(), new RepositorioTemaVisualEmMemoria()),
        );

        self::assertNull($controlador->consultar('ausente'));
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
