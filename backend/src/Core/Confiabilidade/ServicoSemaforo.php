<?php

declare(strict_types=1);

namespace Portal\Core\Confiabilidade;

final class ServicoSemaforo
{
    /** @var array<string, BloqueioSemaforo> */
    private array $bloqueios = [];
    /** @var array<string, string> */
    private array $chavePorToken = [];
    private \Closure $agora;

    public function __construct(callable $agora)
    {
        $this->agora = \Closure::fromCallable($agora);
    }

    public function adquirir(
        string $contratanteId,
        string $tipo,
        string $registroId,
        string $usuarioId,
        int $duracaoSegundos,
    ): BloqueioSemaforo {
        $chave = $this->chave($contratanteId, $tipo, $registroId);
        $agora = ($this->agora)();
        $existente = $this->bloqueios[$chave] ?? null;

        if ($existente !== null && $existente->expiraEm > $agora && $existente->usuarioId !== $usuarioId) {
            throw new SemaforoIndisponivel('Registro em edição por outro usuário.');
        }

        $token = bin2hex(random_bytes(24));
        $bloqueio = new BloqueioSemaforo(
            $token,
            $contratanteId,
            $tipo,
            $registroId,
            $usuarioId,
            $agora + $duracaoSegundos,
        );
        $this->bloqueios[$chave] = $bloqueio;
        $this->chavePorToken[$token] = $chave;

        return $bloqueio;
    }

    public function renovar(string $token, int $duracaoSegundos): BloqueioSemaforo
    {
        $chave = $this->chavePorToken[$token] ?? throw new SemaforoIndisponivel('Semáforo inválido.');
        $existente = $this->bloqueios[$chave] ?? throw new SemaforoIndisponivel('Semáforo inexistente.');
        $agora = ($this->agora)();

        if ($existente->token !== $token || $existente->expiraEm <= $agora) {
            throw new SemaforoIndisponivel('Semáforo expirado.');
        }

        return $this->bloqueios[$chave] = new BloqueioSemaforo(
            $token,
            $existente->contratanteId,
            $existente->tipo,
            $existente->registroId,
            $existente->usuarioId,
            $agora + $duracaoSegundos,
        );
    }

    public function liberar(string $token): void
    {
        $chave = $this->chavePorToken[$token] ?? null;

        if ($chave !== null && ($this->bloqueios[$chave]->token ?? null) === $token) {
            unset($this->bloqueios[$chave], $this->chavePorToken[$token]);
        }
    }

    private function chave(string $contratanteId, string $tipo, string $registroId): string
    {
        return $contratanteId . '|' . $tipo . '|' . $registroId;
    }
}

