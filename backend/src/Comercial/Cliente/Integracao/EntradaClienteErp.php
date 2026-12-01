<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Integracao;

final readonly class EntradaClienteErp
{
    /** @param array<string, mixed> $campos */
    public function __construct(
        public string $contratanteId,
        public string $sistema,
        public string $unidadeId,
        public string $codigoExterno,
        public ?string $correlacaoCriacao = null,
        ?string $cnpj = null,
        public int $versaoErp = 0,
        public array $campos = [],
    ) {
        self::exigirUuid($contratanteId, 'contratante');
        self::exigirUuid($unidadeId, 'unidade');
        if ($correlacaoCriacao !== null) {
            self::exigirUuid($correlacaoCriacao, 'correlação de criação');
        }
        if (trim($sistema) === '' || mb_strlen($sistema) > 120) {
            throw new \InvalidArgumentException('Sistema do ERP é obrigatório e deve possuir até 120 caracteres.');
        }
        if (trim($codigoExterno) === '' || mb_strlen($codigoExterno) > 190) {
            throw new \InvalidArgumentException('Código externo do Cliente é obrigatório e deve possuir até 190 caracteres.');
        }
        if ($versaoErp < 0) {
            throw new \InvalidArgumentException('Versão do ERP não pode ser negativa.');
        }

        $normalizado = $cnpj === null ? null : preg_replace('/\D+/', '', $cnpj);
        $this->cnpj = $normalizado === '' ? null : $normalizado;
    }

    public ?string $cnpj;

    private static function exigirUuid(string $valor, string $campo): void
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $valor) !== 1) {
            throw new \InvalidArgumentException("UUID de {$campo} inválido.");
        }
    }
}
