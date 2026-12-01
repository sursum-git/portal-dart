<?php

declare(strict_types=1);

namespace Portal\Core\Sincronizacao;

final readonly class LoteDelta
{
    /** @param list<AlteracaoSincronizacao> $alteracoes */
    public function __construct(public int $cursor, public array $alteracoes)
    {
    }
}

