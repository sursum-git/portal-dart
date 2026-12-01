<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

use InvalidArgumentException;

final readonly class FiltroClientes
{
    public ?string $texto;
    public ?string $situacaoId;

    public function __construct(
        public string $contratanteId,
        ?string $texto = null,
        ?string $situacaoId = null,
        public int $limite = 50,
        public int $deslocamento = 0,
    ) {
        self::validarUuid($contratanteId, 'contratante');
        if ($situacaoId !== null) {
            self::validarUuid($situacaoId, 'situação');
        }
        if ($limite < 1 || $limite > 200 || $deslocamento < 0) {
            throw new InvalidArgumentException('Paginação do filtro de Clientes inválida.');
        }

        $texto = $texto === null ? null : trim($texto);
        $this->texto = $texto === '' ? null : $texto;
        $this->situacaoId = $situacaoId;
    }

    private static function validarUuid(string $id, string $campo): void
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $id) !== 1) {
            throw new InvalidArgumentException("Identificador de {$campo} inválido.");
        }
    }
}
