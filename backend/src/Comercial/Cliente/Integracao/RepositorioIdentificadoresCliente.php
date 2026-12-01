<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Integracao;

interface RepositorioIdentificadoresCliente
{
    /** @return list<string> */
    public function buscarPorVinculo(EntradaClienteErp $entrada): array;

    /** @return list<string> */
    public function buscarPorCorrelacao(EntradaClienteErp $entrada): array;

    /** @return list<string> */
    public function buscarPorCodigoUnidade(EntradaClienteErp $entrada): array;

    /** @return list<string> */
    public function buscarPorCnpj(EntradaClienteErp $entrada): array;
}
