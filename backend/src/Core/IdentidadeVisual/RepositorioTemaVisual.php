<?php

declare(strict_types=1);

namespace Portal\Core\IdentidadeVisual;

interface RepositorioTemaVisual
{
    public function proximoNumero(string $codigoTema): int;

    public function salvar(VersaoTemaVisual $versao): void;

    public function buscar(string $codigoTema, int $numero): ?VersaoTemaVisual;

    public function consultarPublicado(string $codigoTema): ?VersaoTemaVisual;
}
