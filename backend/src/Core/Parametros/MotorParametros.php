<?php

declare(strict_types=1);

namespace Portal\Core\Parametros;

final class MotorParametros
{
    /** @var list<RegraParametro> */
    private array $regras = [];

    public function adicionar(RegraParametro $regra): void
    {
        foreach ($this->regras as $existente) {
            if ($existente->id === $regra->id && $existente->contratanteId === $regra->contratanteId) {
                throw new \InvalidArgumentException('Regra duplicada.');
            }
        }
        $this->regras[] = $regra;
    }

    /** @param array<string, scalar|null> $entradas */
    public function resolver(
        string $contratanteId,
        string $codigo,
        array $entradas,
        \DateTimeImmutable $momento,
    ): ResultadoParametro {
        $candidatas = array_values(array_filter(
            $this->regras,
            static fn (RegraParametro $regra): bool => $regra->contratanteId === $contratanteId
                && $regra->codigo === $codigo
                && $regra->corresponde($entradas, $momento),
        ));
        usort($candidatas, static function (RegraParametro $a, RegraParametro $b): int {
            return [$b->prioridade, $b->especificidade(), $a->id]
                <=> [$a->prioridade, $a->especificidade(), $b->id];
        });

        if ($candidatas === []) {
            throw new \RuntimeException('Nenhuma regra aplicável.');
        }

        if (isset($candidatas[1])
            && $candidatas[0]->prioridade === $candidatas[1]->prioridade
            && $candidatas[0]->especificidade() === $candidatas[1]->especificidade()) {
            throw new EmpateRegraParametro(sprintf(
                'Empate entre as regras %s e %s.',
                $candidatas[0]->id,
                $candidatas[1]->id,
            ));
        }

        $explicacao = array_map(
            static fn (RegraParametro $regra): array => [
                'regra' => $regra->id,
                'prioridade' => $regra->prioridade,
                'especificidade' => $regra->especificidade(),
            ],
            $candidatas,
        );

        return new ResultadoParametro($candidatas[0]->id, $candidatas[0]->saida, $explicacao);
    }
}

