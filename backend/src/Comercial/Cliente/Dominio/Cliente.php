<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

final class Cliente
{
    /** @var array<string, ClienteUnidade> */
    private array $unidades = [];

    /** @var array<string, DocumentoCliente> */
    private array $documentos = [];

    /** @var array<string, EnderecoCliente> */
    private array $enderecos = [];

    /** @var array<string, ContatoCliente> */
    private array $contatos = [];

    private function __construct(
        private readonly string $id,
        private readonly string $contratanteId,
        private ?string $nomeAbreviado,
        private ?string $razaoSocial,
        private SituacaoCliente $situacao,
        private ?string $codigoErpPadrao = null,
        private int $versao = 0,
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

    /**
     * @param list<ClienteUnidade> $unidades
     * @param list<DocumentoCliente> $documentos
     * @param list<EnderecoCliente> $enderecos
     * @param list<ContatoCliente> $contatos
     */
    public static function reconstituir(
        string $id,
        string $contratanteId,
        ?string $nomeAbreviado,
        ?string $razaoSocial,
        SituacaoCliente $situacao,
        ?string $codigoErpPadrao,
        int $versao,
        array $unidades = [],
        array $documentos = [],
        array $enderecos = [],
        array $contatos = [],
    ): self {
        self::validarUuid($id, 'Cliente');
        self::validarUuid($contratanteId, 'contratante');
        if ($versao < 1) {
            throw new \InvalidArgumentException('Versão persistida de Cliente inválida.');
        }

        $cliente = new self(
            $id,
            $contratanteId,
            self::textoOpcional($nomeAbreviado),
            self::textoOpcional($razaoSocial),
            $situacao,
            self::textoOpcional($codigoErpPadrao),
            $versao,
        );
        foreach ($unidades as $unidade) {
            $cliente->habilitarUnidade($unidade);
        }
        foreach ($documentos as $documento) {
            $cliente->adicionarDocumento($documento);
        }
        foreach ($enderecos as $endereco) {
            $cliente->adicionarEndereco($endereco);
        }
        foreach ($contatos as $contato) {
            $cliente->adicionarContato($contato);
        }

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

    public function codigoErpPadrao(): ?string
    {
        return $this->codigoErpPadrao;
    }

    public function versao(): int
    {
        return $this->versao;
    }

    /** @return list<ClienteUnidade> */
    public function unidades(): array
    {
        return array_values($this->unidades);
    }

    /** @return list<DocumentoCliente> */
    public function documentos(): array
    {
        return array_values($this->documentos);
    }

    /** @return list<EnderecoCliente> */
    public function enderecos(): array
    {
        return array_values($this->enderecos);
    }

    /** @return list<ContatoCliente> */
    public function contatos(): array
    {
        return array_values($this->contatos);
    }

    public function documento(string $id): DocumentoCliente
    {
        return $this->documentos[strtolower($id)] ?? throw new \OutOfBoundsException('Registro não pertence ao Cliente.');
    }

    public function endereco(string $id): EnderecoCliente
    {
        return $this->enderecos[strtolower($id)] ?? throw new \OutOfBoundsException('Registro não pertence ao Cliente.');
    }

    public function contato(string $id): ContatoCliente
    {
        return $this->contatos[strtolower($id)] ?? throw new \OutOfBoundsException('Registro não pertence ao Cliente.');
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
        if (strcasecmp($vinculo->contratanteId(), $this->contratanteId) !== 0
            || strcasecmp($vinculo->clienteId(), $this->id) !== 0) {
            throw new \InvalidArgumentException('Vínculo de unidade não pertence ao Cliente e contratante informados.');
        }

        $this->unidades[strtolower($vinculo->unidadeId())] = $vinculo;
    }

    public function adicionarDocumento(DocumentoCliente $documento): void
    {
        $this->validarFilho($documento->contratanteId(), $documento->clienteId(), 'documento');
        $this->adicionarFilho($this->documentos, $documento->id(), $documento, 'Documento');
    }

    public function adicionarEndereco(EnderecoCliente $endereco): void
    {
        $this->validarFilho($endereco->contratanteId, $endereco->clienteId, 'endereço');
        $this->adicionarFilho($this->enderecos, $endereco->id, $endereco, 'Endereço');
    }

    public function adicionarContato(ContatoCliente $contato): void
    {
        $this->validarFilho($contato->contratanteId, $contato->clienteId, 'contato');
        $this->adicionarFilho($this->contatos, $contato->id, $contato, 'Contato');
    }

    public function atualizarDocumento(DocumentoCliente $documento): void
    {
        $this->validarFilho($documento->contratanteId(), $documento->clienteId(), 'documento');
        $this->atualizarFilho($this->documentos, $documento->id(), $documento, 'Documento');
    }

    public function atualizarEndereco(EnderecoCliente $endereco): void
    {
        $this->validarFilho($endereco->contratanteId, $endereco->clienteId, 'endereço');
        $this->atualizarFilho($this->enderecos, $endereco->id, $endereco, 'Endereço');
    }

    public function atualizarContato(ContatoCliente $contato): void
    {
        $this->validarFilho($contato->contratanteId, $contato->clienteId, 'contato');
        $this->atualizarFilho($this->contatos, $contato->id, $contato, 'Contato');
    }

    public function habilitadoNaUnidade(string $unidadeId): bool
    {
        return isset($this->unidades[strtolower($unidadeId)]);
    }

    public function podeSerPesquisadoNoContratante(string $contratanteId): bool
    {
        return hash_equals(strtolower($this->contratanteId), strtolower($contratanteId));
    }

    public function codigoErpNaUnidade(string $unidadeId): ?string
    {
        return ($this->unidades[strtolower($unidadeId)] ?? null)?->codigoErpEfetivo($this->codigoErpPadrao)
            ?? $this->codigoErpPadrao;
    }

    public function situacaoNaUnidade(string $unidadeId): SituacaoCliente
    {
        return ($this->unidades[strtolower($unidadeId)] ?? null)?->situacaoEfetiva($this->situacao)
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
        $vinculo = $this->unidades[strtolower($unidadeId)] ?? null;

        return $vinculo !== null
            && $this->possuiDadosMinimos()
            && $vinculo->situacaoEfetiva($this->situacao)->permiteOperacaoComercial();
    }

    public function confirmarPersistencia(int $versaoAnterior, int $versaoNova): void
    {
        if ($this->versao !== $versaoAnterior || $versaoNova !== $versaoAnterior + 1 || $versaoNova < 1) {
            throw new \LogicException('Transição de versão de Cliente inválida.');
        }

        $this->versao = $versaoNova;
    }

    private function possuiDadosMinimos(): bool
    {
        return $this->nomeAbreviado !== null && $this->razaoSocial !== null;
    }

    private function validarFilho(string $contratanteId, string $clienteId, string $tipo): void
    {
        if (strcasecmp($contratanteId, $this->contratanteId) !== 0
            || strcasecmp($clienteId, $this->id) !== 0) {
            throw new \InvalidArgumentException("O {$tipo} não pertence ao Cliente e contratante informados.");
        }
    }

    /** @param array<string, object> $colecao */
    private function adicionarFilho(array &$colecao, string $id, object $registro, string $tipo): void
    {
        $chave = strtolower($id);
        if (isset($colecao[$chave])) {
            throw new \InvalidArgumentException("{$tipo} duplicado no agregado.");
        }
        $colecao[$chave] = $registro;
    }

    /** @param array<string, object> $colecao */
    private function atualizarFilho(array &$colecao, string $id, object $registro, string $tipo): void
    {
        $chave = strtolower($id);
        if (!isset($colecao[$chave])) {
            throw new \InvalidArgumentException("{$tipo} não pertence ao agregado.");
        }
        $colecao[$chave] = $registro;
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
