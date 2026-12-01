<?php

declare(strict_types=1);

namespace Portal\Core\IdentidadeVisual;

final class RepositorioTemaVisualEmMemoria implements RepositorioTemaVisual
{
    /** @var array<string, array<int, VersaoTemaVisual>> */
    private array $versoes = [];

    /** @var array<string, int> */
    private array $publicadas = [];

    public function proximoNumero(string $codigoTema): int
    {
        return count($this->versoes[$codigoTema] ?? []) + 1;
    }

    public function salvar(VersaoTemaVisual $versao): void
    {
        $this->versoes[$versao->codigoTema][$versao->numero] = $versao;
        $this->publicadas[$versao->codigoTema] = $versao->numero;
    }

    public function buscar(string $codigoTema, int $numero): ?VersaoTemaVisual
    {
        return $this->versoes[$codigoTema][$numero] ?? null;
    }

    public function consultarPublicado(string $codigoTema): ?VersaoTemaVisual
    {
        $numero = $this->publicadas[$codigoTema] ?? null;

        return $numero === null ? null : $this->buscar($codigoTema, $numero);
    }
}
