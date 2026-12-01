<?php

declare(strict_types=1);

namespace Portal\Core\Comunicacao;

final readonly class Comunicado
{
    /** @param list<string> $setores */
    public function __construct(
        public string $id,
        public string $contratanteId,
        public string $titulo,
        public array $setores,
        public \DateTimeImmutable $vigenciaInicial,
        public \DateTimeImmutable $vigenciaFinal,
    ) {
    }
}

