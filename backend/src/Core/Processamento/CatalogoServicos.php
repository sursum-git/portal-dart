<?php

declare(strict_types=1);

namespace Portal\Core\Processamento;

final class CatalogoServicos
{
    /** @var array<string, array{executor: \Closure, validador: ?\Closure}> */
    private array $servicos = [];

    public function registrar(string $codigo, callable $executor, ?callable $validador = null): void
    {
        if ($codigo === '' || isset($this->servicos[$codigo])) {
            throw new \InvalidArgumentException('C�digo de servi�o vazio ou duplicado.');
        }

        $this->servicos[$codigo] = [
            'executor' => \Closure::fromCallable($executor),
            'validador' => $validador === null ? null : \Closure::fromCallable($validador),
        ];
    }

    /** @param array<string, mixed> $entrada @return array<string, mixed> */
    public function executar(string $codigo, array $entrada): array
    {
        $servico = $this->servicos[$codigo] ?? throw new \InvalidArgumentException('Servi�o n�o registrado.');

        if ($servico['validador'] !== null && !($servico['validador'])($entrada)) {
            throw new \InvalidArgumentException('Entrada incompat�vel com o contrato do servi�o.');
        }

        $saida = ($servico['executor'])($entrada);

        if (!is_array($saida)) {
            throw new \UnexpectedValueException('Servi�o deve retornar um objeto de sa�da.');
        }

        return $saida;
    }
}

