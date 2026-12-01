<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

interface RepositorioClientes
{
    public function salvar(Cliente $cliente): void;

    public function obter(string $contratanteId, string $clienteId): Cliente;

    /** @return list<Cliente> */
    public function buscar(FiltroClientes $filtro): array;
}
