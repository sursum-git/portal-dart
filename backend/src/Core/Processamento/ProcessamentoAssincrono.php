<?php

declare(strict_types=1);

namespace Portal\Core\Processamento;

final class ProcessamentoAssincrono
{
    /**
     * @param array<string, mixed> $entrada
     * @param array<string, mixed>|null $saida
     */
    public function __construct(
        public readonly string $id,
        public readonly string $contratanteId,
        public readonly string $usuarioId,
        public readonly string $servico,
        public readonly array $entrada,
        public readonly string $idempotencia,
        public readonly string $hashEntrada,
        public readonly string $correlacao,
        public readonly ?string $webhookUrl,
        public string $situacao = 'pendente',
        public int $tentativas = 0,
        public int $progresso = 0,
        public ?array $saida = null,
        public ?string $erro = null,
    ) {
    }
}

