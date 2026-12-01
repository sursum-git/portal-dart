<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

final readonly class ClienteUnidade
{
    private function __construct(
        private string $contratanteId,
        private string $clienteId,
        private string $unidadeId,
        private ?string $codigoErpExcecao,
        private ?SituacaoCliente $situacaoExcecao,
    ) {
    }

    public static function habilitar(
        string $contratanteId,
        string $clienteId,
        string $unidadeId,
        ?string $codigoErpExcecao = null,
        ?SituacaoCliente $situacaoExcecao = null,
    ): self {
        self::validarUuid($contratanteId, 'contratante');
        self::validarUuid($clienteId, 'Cliente');
        self::validarUuid($unidadeId, 'unidade');

        $codigoErpExcecao = self::textoOpcional($codigoErpExcecao);

        return new self($contratanteId, $clienteId, $unidadeId, $codigoErpExcecao, $situacaoExcecao);
    }

    public function contratanteId(): string
    {
        return $this->contratanteId;
    }

    public function clienteId(): string
    {
        return $this->clienteId;
    }

    public function unidadeId(): string
    {
        return $this->unidadeId;
    }

    public function codigoErpExcecao(): ?string
    {
        return $this->codigoErpExcecao;
    }

    public function situacaoExcecao(): ?SituacaoCliente
    {
        return $this->situacaoExcecao;
    }

    public function codigoErpEfetivo(?string $codigoPadrao): ?string
    {
        return $this->codigoErpExcecao ?? $codigoPadrao;
    }

    public function situacaoEfetiva(SituacaoCliente $situacaoPadrao): SituacaoCliente
    {
        return $this->situacaoExcecao ?? $situacaoPadrao;
    }

    private static function validarUuid(string $valor, string $campo): void
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $valor) !== 1) {
            throw new \InvalidArgumentException("Identificador de {$campo} inválido.");
        }
    }

    private static function textoOpcional(?string $valor): ?string
    {
        if ($valor === null) {
            return null;
        }

        $valor = trim($valor);

        return $valor === '' ? null : $valor;
    }
}
