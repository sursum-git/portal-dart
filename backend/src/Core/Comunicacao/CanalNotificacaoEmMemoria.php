<?php

declare(strict_types=1);

namespace Portal\Core\Comunicacao;

final class CanalNotificacaoEmMemoria implements CanalNotificacao
{
    /** @var list<array{contratanteId: string, criticidade: string, mensagem: string, correlacao: string}> */
    public array $entregas = [];

    public function __construct(private readonly string $codigo)
    {
    }

    public function codigo(): string
    {
        return $this->codigo;
    }

    public function enviar(string $contratanteId, string $criticidade, string $mensagem, string $correlacao): void
    {
        $this->entregas[] = compact('contratanteId', 'criticidade', 'mensagem', 'correlacao');
    }
}

