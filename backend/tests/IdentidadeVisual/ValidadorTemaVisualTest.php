<?php

declare(strict_types=1);

namespace Testes\IdentidadeVisual;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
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

final class ValidadorTemaVisualTest extends TestCase
{
    public function testRejeitaTokenDesconhecido(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new ValidadorTemaVisual())->validar(array_merge($this->temaValido(), ['corInexistente' => '#123456']));
    }

    public function testRejeitaCorHexadecimalInvalida(): void
    {
        $tema = $this->temaValido();
        $tema['primaria'] = 'azul';

        $this->expectException(InvalidArgumentException::class);

        (new ValidadorTemaVisual())->validar($tema);
    }

    public function testRejeitaContrasteInsuficienteEntreTextoESuperficie(): void
    {
        $tema = $this->temaValido();
        $tema['textoPrimario'] = '#FDFDFD';

        $this->expectException(InvalidArgumentException::class);

        (new ValidadorTemaVisual())->validar($tema);
    }

    public function testAceitaTemaCompletoComVersao(): void
    {
        $tema = $this->temaValido();
        $tema['versao'] = 3;

        self::assertSame($tema, (new ValidadorTemaVisual())->validar($tema));
    }

    /** @return array<string, int|float|string> */
    private function temaValido(): array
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
