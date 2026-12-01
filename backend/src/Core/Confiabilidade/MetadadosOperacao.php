<?php

declare(strict_types=1);

namespace Portal\Core\Confiabilidade;

use InvalidArgumentException;

final readonly class MetadadosOperacao
{
    public string $programa;
    public string $correlacao;
    public string $origem;
    public ?string $ip;
    public ?string $sistemaOperacional;
    public ?string $equipamento;

    public function __construct(
        string $programa,
        string $correlacao,
        string $origem,
        ?string $ip = null,
        ?string $sistemaOperacional = null,
        ?string $equipamento = null,
    ) {
        $programa = trim($programa);
        $origem = trim($origem);
        if ($programa === '' || $origem === '') {
            throw new InvalidArgumentException('Programa e origem da operação são obrigatórios.');
        }
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $correlacao) !== 1) {
            throw new InvalidArgumentException('Identificador de correlação inválido.');
        }
        $ip = self::opcional($ip);
        if ($ip !== null && filter_var($ip, FILTER_VALIDATE_IP) === false) {
            throw new InvalidArgumentException('Endereço IP da operação inválido.');
        }

        $this->programa = $programa;
        $this->correlacao = $correlacao;
        $this->origem = $origem;
        $this->ip = $ip;
        $this->sistemaOperacional = self::opcional($sistemaOperacional);
        $this->equipamento = self::opcional($equipamento);
    }

    private static function opcional(?string $valor): ?string
    {
        if ($valor === null) {
            return null;
        }
        $valor = trim($valor);

        return $valor === '' ? null : $valor;
    }
}
