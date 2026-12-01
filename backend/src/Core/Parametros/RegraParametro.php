<?php

declare(strict_types=1);

namespace Portal\Core\Parametros;

final readonly class RegraParametro
{
    /** @param array<string, scalar|null> $entradas */
    public function __construct(
        public string $id,
        public string $contratanteId,
        public string $codigo,
        public array $entradas,
        public int $prioridade,
        public mixed $saida,
        public \DateTimeImmutable $vigenciaInicial,
        public ?\DateTimeImmutable $vigenciaFinal,
    ) {
        if ($vigenciaFinal !== null && $vigenciaFinal < $vigenciaInicial) {
            throw new \InvalidArgumentException('Vigência final anterior à inicial.');
        }
    }

    /** @param array<string, scalar|null> $valores */
    public function corresponde(array $valores, \DateTimeImmutable $momento): bool
    {
        if ($momento < $this->vigenciaInicial || ($this->vigenciaFinal !== null && $momento > $this->vigenciaFinal)) {
            return false;
        }

        foreach ($this->entradas as $nome => $esperado) {
            if ($esperado !== '*' && (!array_key_exists($nome, $valores) || $valores[$nome] !== $esperado)) {
                return false;
            }
        }

        return true;
    }

    public function especificidade(): int
    {
        return count(array_filter($this->entradas, static fn (mixed $valor): bool => $valor !== '*'));
    }
}

