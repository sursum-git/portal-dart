<?php

declare(strict_types=1);

namespace Portal\Core\InteligenciaArtificial;

final class CatalogoFerramentasIa
{
    /** @var array<string, FerramentaIa> */
    private array $ferramentas = [];

    public function registrar(FerramentaIa $ferramenta): void
    {
        if (!$ferramenta->somenteConsulta || $ferramenta->operacao !== 'consultar') {
            throw new \InvalidArgumentException('A IA aceita apenas ferramentas de consulta.');
        }
        if ($ferramenta->codigo === '' || isset($this->ferramentas[$ferramenta->codigo])) {
            throw new \InvalidArgumentException('Ferramenta vazia ou duplicada.');
        }
        $this->ferramentas[$ferramenta->codigo] = $ferramenta;
    }

    public function obter(string $codigo): FerramentaIa
    {
        return $this->ferramentas[$codigo] ?? throw new \InvalidArgumentException('Ferramenta não registrada.');
    }
}

