<?php

declare(strict_types=1);

namespace Portal\Core\Seguranca;

final class ServicoTokenJwt
{
    private \Closure $agora;

    public function __construct(private readonly string $segredo, callable $agora)
    {
        if (strlen($segredo) < 32) {
            throw new \InvalidArgumentException('Segredo JWT deve possuir ao menos 32 caracteres.');
        }

        $this->agora = \Closure::fromCallable($agora);
    }

    /** Preserva as assinaturas emitidas com o segredo forte já provisionado. */
    public static function doAmbiente(): self
    {
        $segredo = getenv('APP_SECRET');
        if (!is_string($segredo) || strlen(trim($segredo)) < 32) {
            throw new \RuntimeException('APP_SECRET deve conter pelo menos 32 bytes.');
        }
        return new self(hash('sha256', $segredo), static fn (): int => time());
    }

    public function emitir(string $usuarioId, string $contratanteId, int $validadeSegundos = 900): string
    {
        $agora = ($this->agora)();
        $cabecalho = ['alg' => 'HS256', 'typ' => 'JWT'];
        $carga = [
            'sub' => $usuarioId,
            'con' => $contratanteId,
            'iat' => $agora,
            'exp' => $agora + $validadeSegundos,
            'jti' => bin2hex(random_bytes(16)),
        ];
        $conteudo = $this->base64Url(json_encode($cabecalho, JSON_THROW_ON_ERROR)) . '.'
            . $this->base64Url(json_encode($carga, JSON_THROW_ON_ERROR));

        return $conteudo . '.' . $this->base64Url(hash_hmac('sha256', $conteudo, $this->segredo, true));
    }

    public function validar(string $token): IdentidadeToken
    {
        $partes = explode('.', $token);

        if (count($partes) !== 3) {
            throw new TokenInvalido('Token malformado.');
        }

        [$cabecalhoCodificado, $cargaCodificada, $assinatura] = $partes;
        $conteudo = $cabecalhoCodificado . '.' . $cargaCodificada;
        $esperada = $this->base64Url(hash_hmac('sha256', $conteudo, $this->segredo, true));

        if (!hash_equals($esperada, $assinatura)) {
            throw new TokenInvalido('Assinatura inválida.');
        }

        try {
            $cabecalho = json_decode($this->decodificar($cabecalhoCodificado), true, 8, JSON_THROW_ON_ERROR);
            $carga = json_decode($this->decodificar($cargaCodificada), true, 16, JSON_THROW_ON_ERROR);
        } catch (\Throwable $erro) {
            throw new TokenInvalido('Conteúdo inválido.', previous: $erro);
        }

        if (($cabecalho['alg'] ?? null) !== 'HS256'
            || !is_string($carga['sub'] ?? null)
            || !is_string($carga['con'] ?? null)
            || !is_string($carga['jti'] ?? null)
            || !is_int($carga['exp'] ?? null)
            || $carga['exp'] <= ($this->agora)()) {
            throw new TokenInvalido('Declarações inválidas ou expiradas.');
        }

        return new IdentidadeToken($carga['sub'], $carga['con'], $carga['jti'], $carga['exp']);
    }

    private function base64Url(string $valor): string
    {
        return rtrim(strtr(base64_encode($valor), '+/', '-_'), '=');
    }

    private function decodificar(string $valor): string
    {
        $resultado = base64_decode(strtr($valor, '-_', '+/'), true);

        if ($resultado === false) {
            throw new TokenInvalido('Base64 inválido.');
        }

        return $resultado;
    }
}

