<?php

declare(strict_types=1);

namespace Portal\Core\Comunicacao;

final class SolicitacaoAprovacao
{
    /** @param list<string> $aprovadores */
    public function __construct(
        public readonly string $id,
        public readonly string $contratanteId,
        public readonly string $tipo,
        public readonly string $registroId,
        public readonly int $versao,
        public readonly array $aprovadores,
        public string $situacao = 'pendente',
        public ?string $decididoPor = null,
        public ?string $observacao = null,
    ) {
    }
}

