<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

final readonly class Localidade
{
    private function __construct(
        private string $id,
        private string $contratanteId,
        private string $tipo,
        private string $nomeOficial,
        private string $nomeNormalizado,
        private bool $ativa,
    ) {
    }

    public static function criar(
        string $id,
        string $contratanteId,
        string $tipo,
        string $nomeOficial,
        NormalizadorLocalidade $normalizador,
        bool $ativa = true,
    ): self {
        self::validarUuid($id, 'localidade');
        self::validarUuid($contratanteId, 'contratante');
        if (!in_array($tipo, ['pais', 'estado', 'cidade', 'bairro'], true)) {
            throw new \InvalidArgumentException('Tipo de localidade inválido.');
        }
        $nomeOficial = preg_replace('/^[\p{Z}\s]+|[\p{Z}\s]+$/u', '', $nomeOficial) ?? '';
        if ($nomeOficial === '') {
            throw new \InvalidArgumentException('Nome oficial da localidade é obrigatório.');
        }

        return new self(
            $id,
            $contratanteId,
            $tipo,
            $nomeOficial,
            $normalizador->normalizar($nomeOficial),
            $ativa,
        );
    }

    public function id(): string
    {
        return $this->id;
    }

    public function contratanteId(): string
    {
        return $this->contratanteId;
    }

    public function tipo(): string
    {
        return $this->tipo;
    }

    public function nomeOficial(): string
    {
        return $this->nomeOficial;
    }

    public function nomeNormalizado(): string
    {
        return $this->nomeNormalizado;
    }

    public function ativa(): bool
    {
        return $this->ativa;
    }

    private static function validarUuid(string $valor, string $campo): void
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $valor) !== 1) {
            throw new \InvalidArgumentException("Identificador de {$campo} inválido.");
        }
    }
}
