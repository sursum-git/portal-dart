<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Aplicacao;

use InvalidArgumentException;

final readonly class RespostaCliente
{
    /** @param array<string, string> $cabecalhos @param array<string, mixed> $corpo */
    public function __construct(
        public int $status,
        public array $cabecalhos,
        public array $corpo,
    ) {
        if ($status < 100 || $status > 599) {
            throw new InvalidArgumentException('Status HTTP inválido.');
        }
    }

    /** @param array<string, mixed> $corpo */
    public static function sucesso(
        int $status,
        array $corpo,
        string $correlacao,
        ?int $versao = null,
    ): self {
        $cabecalhos = [
            'Content-Type' => 'application/json; charset=utf-8',
            'X-Correlacao' => $correlacao,
        ];
        if ($versao !== null) {
            $cabecalhos['X-Versao'] = (string) $versao;
        }

        if (isset($corpo['situacaoIntegracao'])) {
            $cabecalhos['X-Situacao-Integracao'] = $corpo['situacaoIntegracao'];
        }

        return new self($status, $cabecalhos, $corpo);
    }

    public static function erro(int $status, string $codigo, string $mensagem, string $correlacao): self
    {
        return new self(
            $status,
            ['Content-Type' => 'application/json; charset=utf-8', 'X-Correlacao' => $correlacao],
            ['codigo' => $codigo, 'mensagem' => $mensagem, 'correlacao' => $correlacao],
        );
    }
}
