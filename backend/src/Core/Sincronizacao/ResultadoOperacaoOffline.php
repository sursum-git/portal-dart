<?php

declare(strict_types=1);

namespace Portal\Core\Sincronizacao;

final readonly class ResultadoOperacaoOffline
{
    /** @param array<string, mixed>|null $dadosServidor */
    public function __construct(
        public string $operacaoId,
        public string $situacao,
        public int $versaoServidor,
        public ?array $dadosServidor = null,
    ) {
    }
}

