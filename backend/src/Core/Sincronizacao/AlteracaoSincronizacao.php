<?php

declare(strict_types=1);

namespace Portal\Core\Sincronizacao;

final readonly class AlteracaoSincronizacao
{
    /** @param array<string, mixed> $dados @param list<string> $destinatarios */
    public function __construct(
        public int $sequencia,
        public string $contratanteId,
        public string $entidade,
        public string $registroId,
        public int $versao,
        public array $dados,
        public bool $excluido,
        public array $destinatarios,
    ) {
    }
}

