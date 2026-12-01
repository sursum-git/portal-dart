<?php

declare(strict_types=1);

namespace Portal\Core\Diagnostico;

final class ControladorDiagnostico
{
    public function __construct(
        private readonly string $versaoAplicacao,
    ) {
    }

    /**
     * @return array{situacao: string, versaoAplicacao: string, correlacao: string}
     */
    public function consultar(string $correlacao): array
    {
        return [
            'situacao' => 'ok',
            'versaoAplicacao' => $this->versaoAplicacao,
            'correlacao' => $correlacao,
        ];
    }
}
