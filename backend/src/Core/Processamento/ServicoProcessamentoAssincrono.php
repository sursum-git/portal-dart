<?php

declare(strict_types=1);

namespace Portal\Core\Processamento;

use Portal\Core\Seguranca\AcessoNegado;
use Portal\Core\Seguranca\ContextoAcesso;

final class ServicoProcessamentoAssincrono
{
    /** @var array<string, ProcessamentoAssincrono> */
    private array $processamentos = [];
    /** @var array<string, string> */
    private array $idPorIdempotencia = [];
    /** @var list<array{tipo: string, processamentoId: string, contratanteId: string, correlacao: string}> */
    private array $eventos = [];
    /** @var list<array{url: string, corpo: string, assinatura: string}> */
    private array $webhooks = [];

    public function __construct(
        private readonly CatalogoServicos $catalogo,
        private readonly string $segredoWebhook,
        private readonly int $maximoTentativas = 3,
    ) {
        if (strlen($segredoWebhook) < 32) {
            throw new \InvalidArgumentException('Segredo de webhook muito curto.');
        }
    }

    /** @param array<string, mixed> $entrada */
    public function submeter(
        ContextoAcesso $contexto,
        string $servico,
        array $entrada,
        string $idempotencia,
        string $correlacao,
        ?string $webhookUrl = null,
    ): ProcessamentoAssincrono {
        $chaveIdempotencia = $contexto->contratanteId . '|' . $idempotencia;
        $hashEntrada = hash('sha256', json_encode([$servico, $entrada], JSON_THROW_ON_ERROR));
        $existenteId = $this->idPorIdempotencia[$chaveIdempotencia] ?? null;

        if ($existenteId !== null) {
            $existente = $this->processamentos[$existenteId];
            if (!hash_equals($existente->hashEntrada, $hashEntrada)) {
                throw new \InvalidArgumentException('Chave de idempotência reutilizada com conteúdo diferente.');
            }
            return $existente;
        }

        $id = $this->uuidV4();
        $processamento = new ProcessamentoAssincrono(
            $id,
            $contexto->contratanteId,
            $contexto->usuarioId,
            $servico,
            $entrada,
            $idempotencia,
            $hashEntrada,
            $correlacao,
            $webhookUrl,
        );
        $this->processamentos[$id] = $processamento;
        $this->idPorIdempotencia[$chaveIdempotencia] = $id;
        $this->eventos[] = [
            'tipo' => 'processamento.solicitado',
            'processamentoId' => $id,
            'contratanteId' => $contexto->contratanteId,
            'correlacao' => $correlacao,
        ];

        return $processamento;
    }

    public function processarAteEsvaziar(): void
    {
        $limite = max(1, count($this->processamentos) * $this->maximoTentativas);

        for ($ciclo = 0; $ciclo < $limite; $ciclo++) {
            $pendente = null;
            foreach ($this->processamentos as $processamento) {
                if ($processamento->situacao === 'pendente') {
                    $pendente = $processamento;
                    break;
                }
            }

            if ($pendente === null) {
                return;
            }

            $this->executar($pendente);
        }
    }

    public function consultar(ContextoAcesso $contexto, string $id): ProcessamentoAssincrono
    {
        $processamento = $this->processamentos[$id] ?? throw new \InvalidArgumentException('Processamento inexistente.');

        if ($processamento->contratanteId !== $contexto->contratanteId) {
            throw new AcessoNegado('Processamento não autorizado.');
        }

        return $processamento;
    }

    /** @return list<array{tipo: string, processamentoId: string, contratanteId: string, correlacao: string}> */
    public function eventosPendentes(): array
    {
        return $this->eventos;
    }

    /** @return list<array{url: string, corpo: string, assinatura: string}> */
    public function webhooksPendentes(): array
    {
        return $this->webhooks;
    }

    public function validarAssinaturaWebhook(string $corpo, string $assinatura): bool
    {
        return hash_equals(hash_hmac('sha256', $corpo, $this->segredoWebhook), $assinatura);
    }

    private function executar(ProcessamentoAssincrono $processamento): void
    {
        $processamento->situacao = 'processando';
        $processamento->tentativas++;
        $processamento->progresso = 10;

        try {
            $processamento->saida = $this->catalogo->executar($processamento->servico, $processamento->entrada);
            $processamento->situacao = 'concluido';
            $processamento->progresso = 100;
            $processamento->erro = null;
            $this->registrarConclusao($processamento);
        } catch (\Throwable $erro) {
            $processamento->erro = $erro->getMessage();
            $processamento->progresso = 0;

            if ($processamento->tentativas >= $this->maximoTentativas) {
                $processamento->situacao = 'falhou';
                $this->eventos[] = $this->evento('processamento.falhou', $processamento);
            } else {
                $processamento->situacao = 'pendente';
            }
        }
    }

    private function registrarConclusao(ProcessamentoAssincrono $processamento): void
    {
        $this->eventos[] = $this->evento('processamento.concluido', $processamento);

        if ($processamento->webhookUrl === null) {
            return;
        }

        $corpo = json_encode([
            'processamentoId' => $processamento->id,
            'situacao' => $processamento->situacao,
            'saida' => $processamento->saida,
            'correlacao' => $processamento->correlacao,
        ], JSON_THROW_ON_ERROR);
        $this->webhooks[] = [
            'url' => $processamento->webhookUrl,
            'corpo' => $corpo,
            'assinatura' => hash_hmac('sha256', $corpo, $this->segredoWebhook),
        ];
    }

    /** @return array{tipo: string, processamentoId: string, contratanteId: string, correlacao: string} */
    private function evento(string $tipo, ProcessamentoAssincrono $processamento): array
    {
        return [
            'tipo' => $tipo,
            'processamentoId' => $processamento->id,
            'contratanteId' => $processamento->contratanteId,
            'correlacao' => $processamento->correlacao,
        ];
    }

    private function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4)
            . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }
}

