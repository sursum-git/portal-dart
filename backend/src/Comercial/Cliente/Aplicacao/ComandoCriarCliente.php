<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Aplicacao;

use Portal\Comercial\Cliente\Dominio\SituacaoCliente;

final readonly class ComandoCriarCliente
{
    public function __construct(
        public string $id,
        public string $contratanteId,
        public string $unidadeOrigemId,
        public string $nomeAbreviado,
        public string $razaoSocial,
        public SituacaoCliente $situacaoInicial,
        public ?string $codigoErpPadrao = null,
    ) {
    }
}
