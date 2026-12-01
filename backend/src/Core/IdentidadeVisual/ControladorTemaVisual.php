<?php

declare(strict_types=1);

namespace Portal\Core\IdentidadeVisual;

final readonly class ControladorTemaVisual
{
    public function __construct(private ServicoPublicacaoTemaVisual $servico)
    {
    }

    /** @return array{codigo: string, versao: int, tokens: array<string, int|float|string>}|null */
    public function consultar(string $codigoTema): ?array
    {
        $versao = $this->servico->consultarPublicado($codigoTema);

        if ($versao === null) {
            return null;
        }

        return [
            'codigo' => $versao->codigoTema,
            'versao' => $versao->numero,
            'tokens' => $versao->tokens,
        ];
    }
}
