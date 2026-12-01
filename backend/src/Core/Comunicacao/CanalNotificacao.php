<?php

declare(strict_types=1);

namespace Portal\Core\Comunicacao;

interface CanalNotificacao
{
    public function codigo(): string;

    public function enviar(string $contratanteId, string $criticidade, string $mensagem, string $correlacao): void;
}

