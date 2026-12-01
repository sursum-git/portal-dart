<?php

declare(strict_types=1);

namespace Portal\Core\Confiabilidade;

final readonly class RegistroAuditoria
{
    /**
     * @param array<string, mixed> $antes
     * @param array<string, mixed> $depois
     */
    public function __construct(
        public string $contratanteId,
        public string $tipo,
        public string $registroId,
        public int $versaoAnterior,
        public int $versaoNova,
        public array $antes,
        public array $depois,
        public string $usuarioId,
        public string $programa,
        public string $correlacao,
        public string $ocorridoEm,
    ) {
    }
}

