<?php

declare(strict_types=1);

namespace Portal\Core\InteligenciaArtificial;

final readonly class RespostaAssistente
{
    /** @param list<array{tipo: string, referencia: string}> $fontes */
    public function __construct(
        public string $conteudo,
        public array $fontes,
        public string $ferramenta,
        public string $correlacao,
    ) {
    }
}

