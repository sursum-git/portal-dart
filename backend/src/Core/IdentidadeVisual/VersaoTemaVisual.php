<?php

declare(strict_types=1);

namespace Portal\Core\IdentidadeVisual;

final readonly class VersaoTemaVisual
{
    /** @param array<string, int|float|string> $tokens */
    public function __construct(
        public string $codigoTema,
        public int $numero,
        public array $tokens,
        public ?int $origemReversao = null,
    ) {
    }
}
