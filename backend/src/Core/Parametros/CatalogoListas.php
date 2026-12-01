<?php

declare(strict_types=1);

namespace Portal\Core\Parametros;

final class CatalogoListas
{
    /** @var array<string, list<array{valor: scalar, rotulo: string, dependencias: array<string, scalar>}>> */
    private array $listas = [];

    /** @param list<array{valor: scalar, rotulo: string, dependencias?: array<string, scalar>}> $opcoes */
    public function definir(string $contratanteId, string $codigo, array $opcoes): void
    {
        $normalizadas = [];
        foreach ($opcoes as $opcao) {
            if (!array_key_exists('valor', $opcao) || !isset($opcao['rotulo'])) {
                throw new \InvalidArgumentException('Opção de lista inválida.');
            }
            $normalizadas[] = [
                'valor' => $opcao['valor'],
                'rotulo' => $opcao['rotulo'],
                'dependencias' => $opcao['dependencias'] ?? [],
            ];
        }
        $this->listas[$contratanteId . '|' . $codigo] = $normalizadas;
    }

    /** @param array<string, scalar> $contexto @return list<array{valor: scalar, rotulo: string, dependencias: array<string, scalar>}> */
    public function opcoes(string $contratanteId, string $codigo, array $contexto = []): array
    {
        $opcoes = $this->listas[$contratanteId . '|' . $codigo] ?? [];
        return array_values(array_filter($opcoes, static function (array $opcao) use ($contexto): bool {
            foreach ($opcao['dependencias'] as $campo => $valor) {
                if (($contexto[$campo] ?? null) !== $valor) {
                    return false;
                }
            }
            return true;
        }));
    }
}

