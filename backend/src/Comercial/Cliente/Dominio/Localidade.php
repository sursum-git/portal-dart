<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

use InvalidArgumentException;

final readonly class Localidade
{
    public string $nomeNormalizado;

    public function __construct(
        public string $id,
        public string $contratanteId,
        public string $nivel,
        public string $nomeOficial,
        public ?string $codigoIbge = null,
    ) {
        foreach ([$id, $contratanteId] as $identificador) {
            if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $identificador) !== 1) {
                throw new InvalidArgumentException('A localidade exige UUIDs de localidade e contratante.');
            }
        }
        if (!in_array($nivel, ['pais', 'estado', 'cidade', 'bairro'], true)) {
            throw new InvalidArgumentException('Nível de localidade inválido.');
        }

        $this->nomeNormalizado = NormalizadorLocalidade::normalizar($nomeOficial);
        if ($this->nomeNormalizado === '') {
            throw new InvalidArgumentException('O nome da localidade é obrigatório.');
        }
    }
}
