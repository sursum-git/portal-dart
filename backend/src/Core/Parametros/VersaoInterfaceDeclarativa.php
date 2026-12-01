<?php

declare(strict_types=1);

namespace Portal\Core\Parametros;

final readonly class VersaoInterfaceDeclarativa
{
    /** @param array<string, mixed> $configuracao */
    public function __construct(
        public string $contratanteId,
        public string $codigo,
        public int $numero,
        public array $configuracao,
        public ?int $origemReversao = null,
    ) {
    }
}

