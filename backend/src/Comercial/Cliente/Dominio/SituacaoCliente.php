<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

final readonly class SituacaoCliente
{
    public const string COMPORTAMENTO_ATIVO = 'ativo';
    public const string COMPORTAMENTO_BLOQUEADO = 'bloqueado';
    public const string COMPORTAMENTO_INATIVO = 'inativo';
    public const string COMPORTAMENTO_INCOMPLETO = 'incompleto';

    private function __construct(
        private string $id,
        private string $codigo,
        private string $comportamento,
    ) {
    }

    public static function criar(string $id, string $codigo, string $comportamento): self
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $id) !== 1) {
            throw new \InvalidArgumentException('Identificador da situação de Cliente inválido.');
        }

        $codigo = trim($codigo);
        if ($codigo === '') {
            throw new \InvalidArgumentException('Código da situação de Cliente é obrigatório.');
        }

        if (!in_array($comportamento, self::comportamentosValidos(), true)) {
            throw new \InvalidArgumentException('Comportamento de situação de Cliente inválido.');
        }

        return new self($id, $codigo, $comportamento);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function codigo(): string
    {
        return $this->codigo;
    }

    public function comportamento(): string
    {
        return $this->comportamento;
    }

    public function permiteOperacaoComercial(): bool
    {
        return $this->comportamento === self::COMPORTAMENTO_ATIVO;
    }

    /** @return list<string> */
    private static function comportamentosValidos(): array
    {
        return [
            self::COMPORTAMENTO_ATIVO,
            self::COMPORTAMENTO_BLOQUEADO,
            self::COMPORTAMENTO_INATIVO,
            self::COMPORTAMENTO_INCOMPLETO,
        ];
    }
}
