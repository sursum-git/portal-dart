<?php

declare(strict_types=1);

namespace Portal\Core\Seguranca;

final readonly class IdentidadeToken
{
    public function __construct(
        public string $usuarioId,
        public string $contratanteId,
        public string $identificador,
        public int $expiraEm,
    ) {
    }
}

