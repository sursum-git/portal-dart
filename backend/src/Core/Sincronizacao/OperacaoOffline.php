<?php

declare(strict_types=1);

namespace Portal\Core\Sincronizacao;

final readonly class OperacaoOffline
{
    /** @param array<string, mixed> $dados */
    public function __construct(
        public string $id,
        public string $contratanteId,
        public string $usuarioId,
        public string $entidade,
        public string $registroId,
        public string $tipo,
        public int $versaoBase,
        public array $dados,
    ) {
        if (!in_array($tipo, ['criar', 'alterar', 'excluir'], true)) {
            throw new \InvalidArgumentException('Tipo de operação offline inválido.');
        }
    }
}

