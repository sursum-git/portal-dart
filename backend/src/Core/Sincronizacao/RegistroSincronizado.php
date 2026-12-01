<?php

declare(strict_types=1);

namespace Portal\Core\Sincronizacao;

final readonly class RegistroSincronizado
{
    /** @param array<string, mixed> $dados @param list<string> $usuariosPermitidos */
    public function __construct(
        public string $contratanteId,
        public string $entidade,
        public string $id,
        public int $versao,
        public array $dados,
        public array $usuariosPermitidos,
        public bool $excluido = false,
    ) {
    }
}

