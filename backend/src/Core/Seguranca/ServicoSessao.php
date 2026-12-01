<?php

declare(strict_types=1);

namespace Portal\Core\Seguranca;

final class ServicoSessao
{
    private \Closure $resolverContexto;
    private \Closure $agora;

    public function __construct(
        private readonly ServicoTokenJwt $tokens,
        private readonly RepositorioRefreshTokenEmMemoria $renovacoes,
        callable $resolverContexto,
        callable $agora,
        private readonly int $validadeAcesso = 900,
        private readonly int $validadeRenovacao = 2_592_000,
    ) {
        $this->resolverContexto = \Closure::fromCallable($resolverContexto);
        $this->agora = \Closure::fromCallable($agora);
    }

    public function iniciar(string $usuarioId, string $contratanteId): CredenciaisSessao
    {
        $contexto = ($this->resolverContexto)($usuarioId);

        if (!$contexto instanceof ContextoAcesso || $contexto->contratanteId !== $contratanteId) {
            throw new TokenInvalido('Identidade inválida.');
        }

        return new CredenciaisSessao(
            $this->tokens->emitir($usuarioId, $contratanteId, $this->validadeAcesso),
            $this->renovacoes->criar($usuarioId, $contratanteId, ($this->agora)() + $this->validadeRenovacao),
        );
    }

    public function renovar(string $tokenRenovacao): CredenciaisSessao
    {
        $identidade = $this->renovacoes->consumir($tokenRenovacao);

        return $this->iniciar($identidade['usuario'], $identidade['contratante']);
    }

    public function autenticar(string $tokenAcesso): ContextoAcesso
    {
        $identidade = $this->tokens->validar($tokenAcesso);
        $contexto = ($this->resolverContexto)($identidade->usuarioId);

        if (!$contexto instanceof ContextoAcesso || $contexto->contratanteId !== $identidade->contratanteId) {
            throw new TokenInvalido('Identidade não pertence ao contratante.');
        }

        return $contexto;
    }
}

