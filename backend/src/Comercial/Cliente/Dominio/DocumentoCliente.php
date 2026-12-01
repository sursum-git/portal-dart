<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

use DateTimeImmutable;
use InvalidArgumentException;

final readonly class DocumentoCliente
{
    private function __construct(
        private string $id,
        private string $contratanteId,
        private string $clienteId,
        private TipoDocumento $tipo,
        private string $valorPuro,
        private DateTimeImmutable $inicioEm,
        private ?DateTimeImmutable $fimEm,
        private string $origem,
    ) {
        if ($fimEm !== null && $fimEm <= $inicioEm) {
            throw new InvalidArgumentException('O fim da vigência do documento deve ser posterior ao início.');
        }
    }

    public static function criar(
        string $id,
        string $contratanteId,
        string $clienteId,
        TipoDocumento $tipo,
        string $valor,
        DateTimeImmutable $inicioEm,
        ?DateTimeImmutable $fimEm,
        string $origem,
    ): self {
        return self::reconstituir($id, $contratanteId, $clienteId, $tipo, $tipo->normalizarValor($valor), $inicioEm, $fimEm, $origem);
    }

    public static function reconstituir(
        string $id,
        string $contratanteId,
        string $clienteId,
        TipoDocumento $tipo,
        string $valorPuro,
        DateTimeImmutable $inicioEm,
        ?DateTimeImmutable $fimEm,
        string $origem,
    ): self {
        foreach (['documento' => $id, 'Cliente' => $clienteId] as $campo => $identificador) {
            if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $identificador) !== 1) {
                throw new InvalidArgumentException("Identificador de {$campo} inválido.");
            }
        }

        if (strcasecmp($contratanteId, $tipo->contratanteId()) !== 0) {
            throw new InvalidArgumentException('O tipo de documento deve pertencer ao mesmo contratante.');
        }

        return new self($id, $contratanteId, $clienteId, $tipo, $valorPuro, $inicioEm, $fimEm, $origem);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function contratanteId(): string
    {
        return $this->contratanteId;
    }

    public function clienteId(): string
    {
        return $this->clienteId;
    }

    public function tipo(): TipoDocumento
    {
        return $this->tipo;
    }

    public function valorPuro(): string
    {
        return $this->valorPuro;
    }

    public function inicioEm(): DateTimeImmutable
    {
        return $this->inicioEm;
    }

    public function fimEm(): ?DateTimeImmutable
    {
        return $this->fimEm;
    }

    public function origem(): string
    {
        return $this->origem;
    }

    public function comValor(string $valor): self
    {
        return new self(
            $this->id,
            $this->contratanteId,
            $this->clienteId,
            $this->tipo,
            $this->tipo->normalizarValor($valor),
            $this->inicioEm,
            $this->fimEm,
            $this->origem,
        );
    }

    public function encerrarEm(DateTimeImmutable $fimEm): self
    {
        return new self(
            $this->id,
            $this->contratanteId,
            $this->clienteId,
            $this->tipo,
            $this->valorPuro,
            $this->inicioEm,
            $fimEm,
            $this->origem,
        );
    }
}
