<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

use DateTimeImmutable;
use InvalidArgumentException;

final readonly class ContatoCliente
{
    public string $id;
    public string $contratanteId;
    public string $clienteId;
    public string $meio;
    public string $valor;
    public DateTimeImmutable $inicioEm;
    public ?DateTimeImmutable $fimEm;
    public string $origem;

    /** @var list<array{tipo: TipoContato, principal: bool}> */
    public array $tipos;

    /** @var list<AplicativoComunicacao> */
    public array $aplicativos;

    /**
     * @param list<array{tipo: TipoContato, principal: bool}> $tipos
     * @param list<AplicativoComunicacao> $aplicativos
     */
    public function __construct(
        string $id,
        string $contratanteId,
        string $clienteId,
        string $meio,
        string $valor,
        DateTimeImmutable $inicioEm,
        ?DateTimeImmutable $fimEm,
        string $origem,
        array $tipos = [],
        array $aplicativos = [],
    ) {
        self::validarUuid($id, 'contato');
        self::validarUuid($contratanteId, 'contratante');
        self::validarUuid($clienteId, 'Cliente');
        $meio = self::validarTexto($meio, 'meio');
        $valor = self::validarTexto($valor, 'valor');
        $origem = self::validarTexto($origem, 'origem');
        if ($fimEm !== null && $fimEm <= $inicioEm) {
            throw new InvalidArgumentException('O fim da vigência do contato deve ser posterior ao início.');
        }

        $tiposNormalizados = [];
        $tiposVistos = [];
        foreach ($tipos as $vinculo) {
            if (!is_array($vinculo)
                || !isset($vinculo['tipo'])
                || !$vinculo['tipo'] instanceof TipoContato
                || !array_key_exists('principal', $vinculo)
                || !is_bool($vinculo['principal'])) {
                throw new InvalidArgumentException('Vínculo de finalidade de contato inválido.');
            }
            $tipo = $vinculo['tipo'];
            if (strcasecmp($tipo->contratanteId, $contratanteId) !== 0) {
                throw new InvalidArgumentException('A finalidade deve pertencer ao contratante do contato.');
            }
            $chave = strtolower($tipo->id);
            if (isset($tiposVistos[$chave])) {
                throw new InvalidArgumentException('A finalidade não pode ser vinculada duas vezes ao mesmo contato.');
            }
            $tiposVistos[$chave] = true;
            $normalizado = ['tipo' => $tipo, 'principal' => $vinculo['principal']];
            if (isset($vinculo['periodosPreferencia'])) {
                $normalizado['periodosPreferencia'] = PreferenciaTemporal::doVinculo($vinculo, 'principal', $inicioEm, $fimEm);
            }
            $tiposNormalizados[] = $normalizado;
        }

        $aplicativosNormalizados = [];
        $aplicativosVistos = [];
        foreach ($aplicativos as $aplicativo) {
            if (!$aplicativo instanceof AplicativoComunicacao) {
                throw new InvalidArgumentException('Aplicativo de comunicação inválido.');
            }
            if (strcasecmp($aplicativo->contratanteId, $contratanteId) !== 0) {
                throw new InvalidArgumentException('O aplicativo deve pertencer ao contratante do contato.');
            }
            $chave = strtolower($aplicativo->id);
            if (isset($aplicativosVistos[$chave])) {
                throw new InvalidArgumentException('O aplicativo não pode ser vinculado duas vezes ao mesmo contato.');
            }
            $aplicativosVistos[$chave] = true;
            $aplicativosNormalizados[] = $aplicativo;
        }

        $this->id = $id;
        $this->contratanteId = $contratanteId;
        $this->clienteId = $clienteId;
        $this->meio = $meio;
        $this->valor = $valor;
        $this->inicioEm = $inicioEm;
        $this->fimEm = $fimEm;
        $this->origem = $origem;
        $this->tipos = $tiposNormalizados;
        $this->aplicativos = $aplicativosNormalizados;
    }

    public function possuiTipo(string $tipoId): bool
    {
        foreach ($this->tipos as $vinculo) {
            if (strcasecmp($vinculo['tipo']->id, $tipoId) === 0) {
                return true;
            }
        }

        return false;
    }

    public function periodosPreferencia(string $tipoId): array
    {
        foreach ($this->tipos as $tipo) {
            if (strcasecmp($tipo['tipo']->id, $tipoId) === 0) {
                return PreferenciaTemporal::doVinculo($tipo, 'principal', $this->inicioEm, $this->fimEm);
            }
        }
        return [];
    }

    public function ehPrincipal(string $tipoId, ?DateTimeImmutable $momento = null): bool
    {
        if ($momento !== null) {
            return PreferenciaTemporal::contem($this->periodosPreferencia($tipoId), $momento);
        }
        foreach ($this->tipos as $vinculo) {
            if (strcasecmp($vinculo['tipo']->id, $tipoId) === 0) {
                return $vinculo['principal'];
            }
        }

        return false;
    }

    public function possuiAplicativo(string $aplicativoId): bool
    {
        foreach ($this->aplicativos as $aplicativo) {
            if (strcasecmp($aplicativo->id, $aplicativoId) === 0) {
                return true;
            }
        }

        return false;
    }

    public function vigenteEm(?DateTimeImmutable $momento = null): bool
    {
        $momento ??= new DateTimeImmutable();

        return $this->inicioEm <= $momento && ($this->fimEm === null || $momento < $this->fimEm);
    }

    /** @param array<string, mixed> $alteracoes */
    public function corrigir(array $alteracoes): self
    {
        $campos = ['meio', 'valor', 'origem', 'tipos', 'aplicativos'];
        if (array_diff(array_keys($alteracoes), $campos) !== []) {
            throw new InvalidArgumentException('Campo inválido para correção de contato.');
        }

        return new self(...array_replace(get_object_vars($this), $alteracoes));
    }

    public function comPrincipal(
        string $tipoId,
        bool $principal,
        ?DateTimeImmutable $momento = null,
        ?DateTimeImmutable $ate = null,
    ): self {
        $momento ??= new DateTimeImmutable();
        if ($this->fimEm !== null && ($ate === null || $this->fimEm < $ate)) {
            $ate = $this->fimEm;
        }
        $tipos = $this->tipos;
        $encontrado = false;
        foreach ($tipos as $indice => $vinculo) {
            if (strcasecmp($vinculo['tipo']->id, $tipoId) === 0) {
                $tipos[$indice]['periodosPreferencia'] = PreferenciaTemporal::alterar(
                    $this->periodosPreferencia($tipoId), $principal, $momento, $ate,
                );
                $tipos[$indice]['principal'] = $principal;
                $encontrado = true;
            }
        }
        if (!$encontrado) {
            throw new InvalidArgumentException('O contato não possui a finalidade informada.');
        }

        return new self(...array_replace(get_object_vars($this), ['tipos' => $tipos]));
    }

    public function encerrarEm(DateTimeImmutable $fimEm): self
    {
        if ($this->fimEm !== null && $fimEm > $this->fimEm) {
            throw new InvalidArgumentException('A substituição não pode prolongar a vigência anterior.');
        }

        $tipos = $this->tipos;
        foreach ($tipos as &$tipo) {
            $tipo['periodosPreferencia'] = PreferenciaTemporal::alterar($this->periodosPreferencia($tipo['tipo']->id), false, $fimEm, null);
        }
        return new self(...array_replace(get_object_vars($this), ['fimEm' => $fimEm, 'tipos' => $tipos]));
    }

    private static function validarTexto(string $valor, string $campo): string
    {
        $valor = trim($valor);
        if ($valor === '' || preg_match('/^\s*$/u', $valor) === 1) {
            throw new InvalidArgumentException(ucfirst($campo) . ' do contato é obrigatório.');
        }

        return $valor;
    }

    private static function validarUuid(string $id, string $campo): void
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $id) !== 1) {
            throw new InvalidArgumentException("Identificador de {$campo} inválido.");
        }
    }
}
