<?php

declare(strict_types=1);

namespace Portal\Core\Observabilidade;

use Closure;

final class MiddlewareCorrelacao
{
    public function __construct(
        private readonly GeradorCorrelacao $gerador,
    ) {
    }

    /**
     * @param Closure(string): array<string, mixed> $proxima
     * @param Closure(array{nivel: string, evento: string, correlacao: string}): void $registrar
     * @return array{cabecalhos: array{X-Correlacao: string}, corpo: array<string, mixed>}
     */
    public function processar(?string $correlacaoRecebida, Closure $proxima, Closure $registrar): array
    {
        $correlacao = $this->resolver($correlacaoRecebida);
        $corpo = $proxima($correlacao);

        $registrar([
            'nivel' => 'info',
            'evento' => 'requisicao.concluida',
            'correlacao' => $correlacao,
        ]);

        return [
            'cabecalhos' => ['X-Correlacao' => $correlacao],
            'corpo' => $corpo,
        ];
    }

    private function resolver(?string $correlacaoRecebida): string
    {
        $correlacao = strtolower(trim((string) $correlacaoRecebida));

        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $correlacao) === 1) {
            return $correlacao;
        }

        return $this->gerador->gerar();
    }
}
