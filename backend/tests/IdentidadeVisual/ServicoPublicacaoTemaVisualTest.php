<?php

declare(strict_types=1);

namespace Testes\IdentidadeVisual;

use PHPUnit\Framework\TestCase;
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

final class ServicoPublicacaoTemaVisualTest extends TestCase
{
    public function testPublicaVersoesSequenciaisESempreConsultaAUltima(): void
    {
        $servico = $this->novoServico();

        $primeira = $servico->publicar('portal-principal', $this->tokens('#0057B8'));
        $segunda = $servico->publicar('portal-principal', $this->tokens('#1769AA'));

        self::assertSame(1, $primeira->numero);
        self::assertSame(2, $segunda->numero);
        self::assertSame(2, $servico->consultarPublicado('portal-principal')->numero);
        self::assertSame('#1769AA', $servico->consultarPublicado('portal-principal')->tokens['primaria']);
    }

    public function testReverterCriaNovaVersaoComConteudoDaVersaoAnterior(): void
    {
        $servico = $this->novoServico();
        $servico->publicar('portal-principal', $this->tokens('#0057B8'));
        $servico->publicar('portal-principal', $this->tokens('#1769AA'));

        $reversao = $servico->reverter('portal-principal', 1);

        self::assertSame(3, $reversao->numero);
        self::assertSame('#0057B8', $reversao->tokens['primaria']);
        self::assertSame(1, $reversao->origemReversao);
    }

    private function novoServico(): ServicoPublicacaoTemaVisual
    {
        return new ServicoPublicacaoTemaVisual(
            new ValidadorTemaVisual(),
            new RepositorioTemaVisualEmMemoria(),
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
