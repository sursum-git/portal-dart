<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

final readonly class SituacaoCliente
{
    public const string ATIVO = 'ativo';
    public const string BLOQUEADO = 'bloqueado';
    public const string INATIVO = 'inativo';
    public const string INCOMPLETO = 'incompleto';

    private function __construct(private string $codigo)
    {
    }

    public static function ativo(): self
    {
        return new self(self::ATIVO);
    }

    public static function bloqueado(): self
    {
        return new self(self::BLOQUEADO);
    }

    public static function inativo(): self
    {
        return new self(self::INATIVO);
    }

    public static function incompleto(): self
    {
        return new self(self::INCOMPLETO);
    }

    public static function deCodigo(string $codigo): self
    {
        return match ($codigo) {
            self::ATIVO => self::ativo(),
            self::BLOQUEADO => self::bloqueado(),
            self::INATIVO => self::inativo(),
            self::INCOMPLETO => self::incompleto(),
            default => throw new \InvalidArgumentException('Comportamento de situação de Cliente inválido.'),
        };
    }

    public function codigo(): string
    {
        return $this->codigo;
    }

    public function permiteOperacaoComercial(): bool
    {
        return $this->codigo === self::ATIVO;
    }
}
