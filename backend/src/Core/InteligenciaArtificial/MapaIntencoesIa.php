<?php

declare(strict_types=1);

namespace Portal\Core\InteligenciaArtificial;

final class MapaIntencoesIa
{
    /** @var list<array{codigo: string, padrao: string, ferramenta: string, extrator: \Closure}> */
    private array $intencoes = [];

    /** @param callable(array<int|string, string>): array<string, mixed> $extrator */
    public function registrar(string $codigo, string $padrao, string $ferramenta, callable $extrator): void
    {
        if ($codigo === '' || $ferramenta === '' || @preg_match($padrao, '') === false) {
            throw new \InvalidArgumentException('Definição de intenção inválida.');
        }
        foreach ($this->intencoes as $intencao) {
            if ($intencao['codigo'] === $codigo) {
                throw new \InvalidArgumentException('Intenção duplicada.');
            }
        }
        $this->intencoes[] = [
            'codigo' => $codigo,
            'padrao' => $padrao,
            'ferramenta' => $ferramenta,
            'extrator' => \Closure::fromCallable($extrator),
        ];
    }

    public function interpretar(string $texto): ?IntencaoIa
    {
        $texto = trim($texto);
        if ($texto === '' || strlen($texto) > 1000) {
            return null;
        }
        foreach ($this->intencoes as $intencao) {
            $capturas = [];
            if (preg_match($intencao['padrao'], $texto, $capturas) === 1) {
                return new IntencaoIa(
                    $intencao['codigo'],
                    $intencao['ferramenta'],
                    ($intencao['extrator'])($capturas),
                );
            }
        }
        return null;
    }
}

