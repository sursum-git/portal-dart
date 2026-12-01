<?php

declare(strict_types=1);

namespace Portal\Core\Seguranca;

final readonly class ContextoAcesso
{
    /**
     * @param list<string> $unidades
     * @param list<Permissao> $permissoes
     */
    public function __construct(
        public string $usuarioId,
        public string $contratanteId,
        public array $unidades,
        public array $permissoes,
        public int $versaoAutorizacao,
    ) {
    }
}

