<?php

declare(strict_types=1);

namespace Portal\Core\Confiabilidade;

final readonly class RegistroVersionado
{
    /** @param array<string, mixed> $dados */
    public function __construct(
        public string $contratanteId,
        public string $tipo,
        public string $id,
        public int $versao,
        public array $dados,
    ) {
    }
}

