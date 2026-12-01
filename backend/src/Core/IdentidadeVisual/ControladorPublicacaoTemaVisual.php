<?php

declare(strict_types=1);

namespace Portal\Core\IdentidadeVisual;

final readonly class ControladorPublicacaoTemaVisual
{
    public function __construct(private ServicoPublicacaoTemaVisual $servico)
    {
    }

    /** @param array<string, int|float|string> $tokens
     * @return array{codigo: string, versao: int, tokens: array<string, int|float|string>}
     */
    public function publicar(string $codigoTema, array $tokens): array
    {
        return $this->resposta($this->servico->publicar($codigoTema, $tokens));
    }

    /** @return array{codigo: string, versao: int, tokens: array<string, int|float|string>} */
    public function reverter(string $codigoTema, int $numeroOrigem): array
    {
        return $this->resposta($this->servico->reverter($codigoTema, $numeroOrigem));
    }

    /** @return array{codigo: string, versao: int, tokens: array<string, int|float|string>} */
    private function resposta(VersaoTemaVisual $versao): array
    {
        return [
            'codigo' => $versao->codigoTema,
            'versao' => $versao->numero,
            'tokens' => $versao->tokens,
        ];
    }
}
