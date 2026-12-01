<?php

declare(strict_types=1);

namespace Portal\Core\IdentidadeVisual;

use InvalidArgumentException;
use RuntimeException;

final readonly class ServicoPublicacaoTemaVisual
{
    public function __construct(
        private ValidadorTemaVisual $validador,
        private RepositorioTemaVisual $repositorio,
    ) {
    }

    /** @param array<string, int|float|string> $tokens */
    public function publicar(string $codigoTema, array $tokens): VersaoTemaVisual
    {
        $this->validarCodigo($codigoTema);
        $tokensValidados = $this->validador->validar($tokens);

        $versao = new VersaoTemaVisual(
            codigoTema: $codigoTema,
            numero: $this->repositorio->proximoNumero($codigoTema),
            tokens: $tokensValidados,
        );
        $this->repositorio->salvar($versao);

        return $versao;
    }

    public function reverter(string $codigoTema, int $numeroOrigem): VersaoTemaVisual
    {
        $origem = $this->repositorio->buscar($codigoTema, $numeroOrigem);

        if ($origem === null) {
            throw new RuntimeException('Versão de tema visual não encontrada para reversão.');
        }

        $versao = new VersaoTemaVisual(
            codigoTema: $codigoTema,
            numero: $this->repositorio->proximoNumero($codigoTema),
            tokens: $origem->tokens,
            origemReversao: $origem->numero,
        );
        $this->repositorio->salvar($versao);

        return $versao;
    }

    public function consultarPublicado(string $codigoTema): ?VersaoTemaVisual
    {
        return $this->repositorio->consultarPublicado($codigoTema);
    }

    private function validarCodigo(string $codigoTema): void
    {
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $codigoTema) !== 1) {
            throw new InvalidArgumentException('Código de tema visual inválido.');
        }
    }
}
