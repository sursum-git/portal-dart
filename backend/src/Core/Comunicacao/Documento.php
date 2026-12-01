<?php

declare(strict_types=1);

namespace Portal\Core\Comunicacao;

final readonly class Documento
{
    /** @param list<string> $setores @param list<string> $usuarios */
    public function __construct(
        public string $id,
        public string $contratanteId,
        public string $nome,
        public string $chaveArmazenamento,
        public string $hash,
        public array $setores,
        public array $usuarios,
    ) {
    }
}

