<?php

declare(strict_types=1);

namespace Portal\Core\Comunicacao;

final readonly class MensagemInterna
{
    public function __construct(
        public string $id,
        public string $conversaId,
        public string $autorId,
        public string $texto,
    ) {
    }
}

