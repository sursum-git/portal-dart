<?php

declare(strict_types=1);

namespace Portal\Core\InteligenciaArtificial;

final class FerramentaIa
{
    public readonly \Closure $executor;

    public function __construct(
        public readonly string $codigo,
        public readonly string $recurso,
        public readonly string $operacao,
        public readonly bool $somenteConsulta,
        callable $executor,
    ) {
        $this->executor = \Closure::fromCallable($executor);
    }

    /** @param array<string, mixed> $argumentos @return array<string, mixed> */
    public function executar(array $argumentos): array
    {
        $resultado = ($this->executor)($argumentos);
        if (!is_array($resultado)) {
            throw new \UnexpectedValueException('Ferramenta deve retornar objeto.');
        }
        return $resultado;
    }
}

