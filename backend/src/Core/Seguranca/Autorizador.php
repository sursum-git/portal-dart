<?php

declare(strict_types=1);

namespace Portal\Core\Seguranca;

final class Autorizador
{
    public function exigir(
        ContextoAcesso $contexto,
        string $recurso,
        string $operacao,
        string $contratanteId,
        string $unidadeId,
    ): void {
        if ($contexto->contratanteId !== $contratanteId || !in_array($unidadeId, $contexto->unidades, true)) {
            throw new AcessoNegado('Operação não autorizada.');
        }

        foreach ($contexto->permissoes as $permissao) {
            if ($permissao->corresponde($recurso, $operacao, $unidadeId)) {
                return;
            }
        }

        throw new AcessoNegado('Operação não autorizada.');
    }
}

