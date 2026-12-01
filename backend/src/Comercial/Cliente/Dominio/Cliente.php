<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

final class Cliente
{
    /** @var array<string, ClienteUnidade> */
    private array $unidades = [];

    private function __construct(
        private readonly string $id,
        private readonly string $contratanteId,
        private ?string $nomeAbreviado,
        private ?string $razaoSocial,
        private SituacaoCliente $situacao,
        private ?string $codigoErpPadrao = null,
    ) {
    }

    public static function criar(
        string $id,
        string $contratanteId,
        string $unidadeOrigemId,
        string $nomeAbreviado,
        string $razaoSocial,
        SituacaoCliente $situacaoInicial,
    ): self {
        self::validarUuid($id, 'Cliente');
        self::validarUuid($contratanteId, 'contratante');
        self::validarUuid($unidadeOrigemId, 'unidade de origem');
        if ($situacaoInicial->comportamento() !== SituacaoCliente::COMPORTAMENTO_ATIVO) {
            throw new \InvalidArgumentException('Criação normal de Cliente exige situação com comportamento ativo.');
        }

        $cliente = new self(
            $id,
            $contratanteId,
            self::textoObrigatorio($nomeAbreviado, 'Nome abreviado'),
            self::textoObrigatorio($razaoSocial, 'Razão social'),
            $situacaoInicial,
        );
        $cliente->habilitarUnidade(ClienteUnidade::habilitar($contratanteId, $id, $unidadeOrigemId));

        return $cliente;
    }

    public static function receberIncompleto(
        string $id,
        string $contratanteId,
        string $unidadeOrigemId,
        ?string $nomeAbreviado = null,
        ?string $razaoSocial = null,
        ?SituacaoCliente $situacaoIncompleta = null,
    ): self {
        self::validarUuid($id, 'Cliente');
        self::validarUuid($contratanteId, 'contratante');
        self::validarUuid($unidadeOrigemId, 'unidade de origem');
        if ($situacaoIncompleta === null
            || $situacaoIncompleta->comportamento() !== SituacaoCliente::COMPORTAMENTO_INCOMPLETO
        ) {
            throw new \InvalidArgumentException('Recepção parcial de Cliente exige situação com comportamento incompleto.');
        }

        $cliente = new self(
            $id,
            $contratanteId,
            self::textoOpcional($nomeAbreviado),
            self::textoOpcional($razaoSocial),
            $situacaoIncompleta,
        );
        $cliente->habilitarUnidade(ClienteUnidade::habilitar($contratanteId, $id, $unidadeOrigemId));

        return $cliente;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function contratanteId(): string
    {
        return $this->contratanteId;
    }

    public function nomeAbreviado(): ?string
    {
        return $this->nomeAbreviado;
    }

    public function razaoSocial(): ?string
    {
        return $this->razaoSocial;
    }

    public function situacao(): SituacaoCliente
    {
        return $this->situacao;
    }

    public function completarDados(string $nomeAbreviado, string $razaoSocial): void
    {
        $this->nomeAbreviado = self::textoObrigatorio($nomeAbreviado, 'Nome abreviado');
        $this->razaoSocial = self::textoObrigatorio($razaoSocial, 'Razão social');
    }

    public function alterarCodigoErpPadrao(?string $codigo): void
    {
        $this->codigoErpPadrao = self::textoOpcional($codigo);
    }

    public function habilitarUnidade(ClienteUnidade $vinculo): void
    {
        if ($vinculo->contratanteId() !== $this->contratanteId || $vinculo->clienteId() !== $this->id) {
            throw new \InvalidArgumentException('Vínculo de unidade não pertence ao Cliente e contratante informados.');
        }

        $this->unidades[$vinculo->unidadeId()] = $vinculo;
    }

    public function habilitadoNaUnidade(string $unidadeId): bool
    {
        return isset($this->unidades[$unidadeId]);
    }

    public function podeSerPesquisadoNoContratante(string $contratanteId): bool
    {
        return hash_equals($this->contratanteId, $contratanteId);
    }

    public function codigoErpNaUnidade(string $unidadeId): ?string
    {
        return ($this->unidades[$unidadeId] ?? null)?->codigoErpEfetivo($this->codigoErpPadrao)
            ?? $this->codigoErpPadrao;
    }

    public function situacaoNaUnidade(string $unidadeId): SituacaoCliente
    {
        return ($this->unidades[$unidadeId] ?? null)?->situacaoEfetiva($this->situacao)
            ?? $this->situacao;
    }

    public function alterarSituacao(SituacaoCliente $situacao): void
    {
        if ($situacao->permiteOperacaoComercial() && !$this->possuiDadosMinimos()) {
            throw new DadosClienteIncompletos('Cliente sem nome abreviado ou razão social não pode ficar ativo.');
        }

        $this->situacao = $situacao;
    }

    public function podeParticiparOperacaoComercial(): bool
    {
        if (!$this->possuiDadosMinimos()) {
            return false;
        }

        foreach ($this->unidades as $vinculo) {
            if ($vinculo->situacaoEfetiva($this->situacao)->permiteOperacaoComercial()) {
                return true;
            }
        }

        return false;
    }

    public function podeParticiparOperacaoComercialNaUnidade(string $unidadeId): bool
    {
        $vinculo = $this->unidades[$unidadeId] ?? null;

        return $vinculo !== null
            && $this->possuiDadosMinimos()
            && $vinculo->situacaoEfetiva($this->situacao)->permiteOperacaoComercial();
    }

    private function possuiDadosMinimos(): bool
    {
        return $this->nomeAbreviado !== null && $this->razaoSocial !== null;
    }

    private static function validarUuid(string $valor, string $campo): void
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $valor) !== 1) {
            throw new \InvalidArgumentException("Identificador de {$campo} inválido.");
        }
    }

    private static function textoObrigatorio(string $valor, string $campo): string
    {
        $valor = trim($valor);
        if ($valor === '') {
            throw new \InvalidArgumentException("{$campo} é obrigatório.");
        }

        return $valor;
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
