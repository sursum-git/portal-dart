<?php

declare(strict_types=1);

namespace Portal\Core\Diagnostico;

use Portal\Core\Observabilidade\GeradorCorrelacao;

final class IdentificadorCorrelacao
{
    public function __construct(
        private readonly GeradorCorrelacao $gerador = new GeradorCorrelacao(),
    ) {
    }

    public function resolver(?string $correlacaoRecebida): string
    {
        $correlacao = strtolower(trim((string) $correlacaoRecebida));

        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $correlacao) === 1) {
            return $correlacao;
        }

        return $this->gerador->gerar();
    }
}
