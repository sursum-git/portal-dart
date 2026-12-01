<?php

declare(strict_types=1);

namespace Testes\IdentidadeVisual;

use PHPUnit\Framework\TestCase;
use Portal\Core\IdentidadeVisual\ControladorPublicacaoTemaVisual;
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

final class ControladorPublicacaoTemaVisualTest extends TestCase
{
    public function testPublicaETornaVersaoSemDadosInternos(): void
    {
        $controlador = $this->novoControlador();

        $resposta = $controlador->publicar('portal-principal', $this->tokens('#0057B8'));

        self::assertSame('portal-principal', $resposta['codigo']);
        self::assertSame(1, $resposta['versao']);
        self::assertSame('#0057B8', $resposta['tokens']['primaria']);
        self::assertArrayNotHasKey('origemReversao', $resposta);
    }

    public function testReverteParaVersaoSolicitada(): void
    {
        $controlador = $this->novoControlador();
        $controlador->publicar('portal-principal', $this->tokens('#0057B8'));
        $controlador->publicar('portal-principal', $this->tokens('#1769AA'));

        $resposta = $controlador->reverter('portal-principal', 1);

        self::assertSame(3, $resposta['versao']);
        self::assertSame('#0057B8', $resposta['tokens']['primaria']);
    }

    private function novoControlador(): ControladorPublicacaoTemaVisual
    {
        return new ControladorPublicacaoTemaVisual(
            new ServicoPublicacaoTemaVisual(new ValidadorTemaVisual(), new RepositorioTemaVisualEmMemoria()),
        );
    }

    /** @return array<string, int|float|string> */
    private function tokens(string $primaria): array
    {
        return [
            'primaria' => $primaria,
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
