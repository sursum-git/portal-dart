<?php

declare(strict_types=1);

namespace Portal\Core\Seguranca;

final class RepositorioRefreshTokenEmMemoria
{
    /** @var array<string, array{usuario: string, contratante: string, expira: int, consumido: bool}> */
    private array $tokens = [];
    private \Closure $agora;

    public function __construct(callable $agora)
    {
        $this->agora = \Closure::fromCallable($agora);
    }

    public function criar(string $usuarioId, string $contratanteId, int $expiraEm): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $this->tokens[hash('sha256', $token)] = [
            'usuario' => $usuarioId,
            'contratante' => $contratanteId,
            'expira' => $expiraEm,
            'consumido' => false,
        ];

        return $token;
    }

    /** @return array{usuario: string, contratante: string} */
    public function consumir(string $token): array
    {
        $chave = hash('sha256', $token);
        $registro = $this->tokens[$chave] ?? null;

        if ($registro === null || $registro['consumido'] || $registro['expira'] <= ($this->agora)()) {
            throw new TokenInvalido('Token de renovação inválido.');
        }

        $this->tokens[$chave]['consumido'] = true;

        return ['usuario' => $registro['usuario'], 'contratante' => $registro['contratante']];
    }
}

