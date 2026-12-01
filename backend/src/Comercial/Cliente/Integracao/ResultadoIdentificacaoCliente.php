<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Integracao;

final readonly class ResultadoIdentificacaoCliente
{
    /** @param list<string> $candidatos */
    private function __construct(
        public string $situacao,
        public ?string $clienteId,
        public array $candidatos,
        public ?string $criterio,
    ) {
    }

    public static function identificado(string $clienteId, string $criterio): self
    {
        return new self('identificado', $clienteId, [], $criterio);
    }

    public static function novo(): self
    {
        return new self('novo', null, [], null);
    }

    /** @param list<string> $candidatos */
    public static function ambiguo(array $candidatos, string $criterio): self
    {
        $unicos = array_values(array_unique(array_map('strval', $candidatos)));
        sort($unicos);

        return new self('ambiguo', null, $unicos, $criterio);
    }
}
