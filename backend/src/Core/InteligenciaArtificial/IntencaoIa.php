<?php

declare(strict_types=1);

namespace Portal\Core\InteligenciaArtificial;

final readonly class IntencaoIa
{
    /** @param array<string, mixed> $argumentos */
    public function __construct(
        public string $codigo,
        public string $ferramenta,
        public array $argumentos,
    ) {
    }
}

