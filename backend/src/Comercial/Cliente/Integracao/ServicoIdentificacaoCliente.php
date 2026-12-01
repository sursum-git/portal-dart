<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Integracao;

final readonly class ServicoIdentificacaoCliente
{
    public function __construct(private RepositorioIdentificadoresCliente $repositorio)
    {
    }

    public function identificar(EntradaClienteErp $entrada): ResultadoIdentificacaoCliente
    {
        $etapas = [
            'vinculo' => fn (): array => $this->repositorio->buscarPorVinculo($entrada),
            'correlacao' => fn (): array => $this->repositorio->buscarPorCorrelacao($entrada),
            'codigo_unidade' => fn (): array => $this->repositorio->buscarPorCodigoUnidade($entrada),
            'cnpj' => fn (): array => $this->repositorio->buscarPorCnpj($entrada),
        ];

        foreach ($etapas as $criterio => $buscar) {
            $candidatos = array_values(array_unique(array_map('strval', $buscar())));
            if (count($candidatos) === 1) {
                return ResultadoIdentificacaoCliente::identificado($candidatos[0], $criterio);
            }
            if (count($candidatos) > 1) {
                return ResultadoIdentificacaoCliente::ambiguo($candidatos, $criterio);
            }
        }

        return ResultadoIdentificacaoCliente::novo();
    }
}
