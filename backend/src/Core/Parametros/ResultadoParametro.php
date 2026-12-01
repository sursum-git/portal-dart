<?php

declare(strict_types=1);

namespace Portal\Core\Parametros;

final readonly class ResultadoParametro
{
    /** @param list<array{regra: string, prioridade: int, especificidade: int}> $explicacao */
    public function __construct(public string $regraId, public mixed $saida, public array $explicacao)
    {
    }
}

