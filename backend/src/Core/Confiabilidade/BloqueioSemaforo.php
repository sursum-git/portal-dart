<?php

declare(strict_types=1);

namespace Portal\Core\Confiabilidade;

final readonly class BloqueioSemaforo
{
    public function __construct(
        public string $token,
        public string $contratanteId,
        public string $tipo,
        public string $registroId,
        public string $usuarioId,
        public int $expiraEm,
    ) {
    }
}

