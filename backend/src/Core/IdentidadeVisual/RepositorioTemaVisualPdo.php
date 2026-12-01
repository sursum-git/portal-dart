<?php

declare(strict_types=1);

namespace Portal\Core\IdentidadeVisual;

use JsonException;
use PDO;

final readonly class RepositorioTemaVisualPdo implements RepositorioTemaVisual
{
    public function __construct(private PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function proximoNumero(string $codigoTema): int
    {
        $comando = $this->pdo->prepare(
            'SELECT COALESCE(MAX(numero), 0) + 1 AS proximo_numero
             FROM versao_tema_visual
             WHERE codigo_tema = :codigoTema',
        );
        $comando->execute(['codigoTema' => $codigoTema]);

        return (int) $comando->fetchColumn();
    }

    public function salvar(VersaoTemaVisual $versao): void
    {
        $comando = $this->pdo->prepare(
            'INSERT INTO versao_tema_visual (codigo_tema, numero, tokens, origem_reversao)
             VALUES (:codigoTema, :numero, :tokens, :origemReversao)',
        );
        $comando->execute([
            'codigoTema' => $versao->codigoTema,
            'numero' => $versao->numero,
            'tokens' => json_encode($versao->tokens, JSON_THROW_ON_ERROR),
            'origemReversao' => $versao->origemReversao,
        ]);
    }

    public function buscar(string $codigoTema, int $numero): ?VersaoTemaVisual
    {
        $comando = $this->pdo->prepare(
            'SELECT codigo_tema, numero, tokens, origem_reversao
             FROM versao_tema_visual
             WHERE codigo_tema = :codigoTema AND numero = :numero',
        );
        $comando->execute(['codigoTema' => $codigoTema, 'numero' => $numero]);
        $linha = $comando->fetch(PDO::FETCH_ASSOC);

        return $linha === false ? null : $this->mapear($linha);
    }

    public function consultarPublicado(string $codigoTema): ?VersaoTemaVisual
    {
        $comando = $this->pdo->prepare(
            'SELECT codigo_tema, numero, tokens, origem_reversao
             FROM versao_tema_visual
             WHERE codigo_tema = :codigoTema
             ORDER BY numero DESC
             LIMIT 1',
        );
        $comando->execute(['codigoTema' => $codigoTema]);
        $linha = $comando->fetch(PDO::FETCH_ASSOC);

        return $linha === false ? null : $this->mapear($linha);
    }

    /** @param array<string, mixed> $linha */
    private function mapear(array $linha): VersaoTemaVisual
    {
        try {
            $tokens = json_decode((string) $linha['tokens'], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $erro) {
            throw new \RuntimeException('Tokens persistidos em formato inválido.', previous: $erro);
        }

        return new VersaoTemaVisual(
            codigoTema: (string) $linha['codigo_tema'],
            numero: (int) $linha['numero'],
            tokens: $tokens,
            origemReversao: $linha['origem_reversao'] === null ? null : (int) $linha['origem_reversao'],
        );
    }
}
