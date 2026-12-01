<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

use DateTimeImmutable;
use InvalidArgumentException;

final readonly class EnderecoCliente
{
    public string $paisId;
    public ?string $estadoId;
    public ?string $cidadeId;
    public ?string $bairroId;
    public ?string $numero;

    /** @var list<array{tipoId: string, padrao: bool}> */
    public array $tipos;

    /** @param list<array{tipoId: string, padrao: bool}> $tipos */
    public function __construct(
        public string $id,
        public string $contratanteId,
        public string $clienteId,
        Localidade|string $paisId,
        Localidade|string|null $estadoId,
        Localidade|string|null $cidadeId,
        Localidade|string|null $bairroId,
        public ?string $cep,
        public string $logradouro,
        ?string $numero,
        public ?string $complemento,
        public bool $semNumero,
        public bool $cepGenerico,
        public ?float $latitude,
        public ?float $longitude,
        public DateTimeImmutable $inicioEm,
        public ?DateTimeImmutable $fimEm,
        public string $origem,
        array $tipos = [],
    ) {
        self::validarUuid($id, 'endereço');
        self::validarUuid($contratanteId, 'contratante');
        self::validarUuid($clienteId, 'Cliente');
        $porTipo = [];
        foreach ($tipos as $vinculo) {
            if (!is_array($vinculo) || !is_string($vinculo['tipoId'] ?? null) || !is_bool($vinculo['padrao'] ?? null)) {
                throw new InvalidArgumentException('Vínculo de tipo de endereço inválido.');
            }
            $tipoId = strtolower($vinculo['tipoId']);
            self::validarUuid($tipoId, 'tipo de endereço');
            if (isset($porTipo[$tipoId])) {
                throw new InvalidArgumentException('Tipo de endereço duplicado.');
            }
            $porTipo[$tipoId] = ['tipoId' => $tipoId, 'padrao' => $vinculo['padrao']];
            if (isset($vinculo['periodosPreferencia'])) {
                $porTipo[$tipoId]['periodosPreferencia'] = PreferenciaTemporal::doVinculo($vinculo, 'padrao', $inicioEm, $fimEm);
            }
        }
        ksort($porTipo);
        $this->tipos = array_values($porTipo);
        $this->paisId = $this->identificarLocalidade($paisId, 'pais');
        $this->estadoId = $this->identificarLocalidade($estadoId, 'estado');
        $this->cidadeId = $this->identificarLocalidade($cidadeId, 'cidade');
        $this->bairroId = $this->identificarLocalidade($bairroId, 'bairro');

        if (($cidadeId !== null && $estadoId === null) || ($bairroId !== null && $cidadeId === null)) {
            throw new InvalidArgumentException('Cidade exige estado e bairro exige cidade.');
        }
        if ($fimEm !== null && $fimEm <= $inicioEm) {
            throw new InvalidArgumentException('O fim da vigência deve ser posterior ao início.');
        }
        if (($latitude !== null && (!is_finite($latitude) || abs($latitude) > 90))
            || ($longitude !== null && (!is_finite($longitude) || abs($longitude) > 180))) {
            throw new InvalidArgumentException('Coordenadas do endereço fora dos limites.');
        }

        $numeroVazio = trim($numero ?? '') === '';
        if ($numeroVazio !== $semNumero) {
            throw new InvalidArgumentException('Informe um número ou marque o endereço como sem número.');
        }
        $this->numero = $numeroVazio ? null : $numero;
    }

    /** @param array<string, mixed> $alteracoes Campos postais, geográficos ou de origem a corrigir. */
    public function corrigir(array $alteracoes): self
    {
        $campos = [
            'paisId', 'estadoId', 'cidadeId', 'bairroId', 'cep', 'logradouro', 'numero', 'complemento',
            'semNumero', 'cepGenerico', 'latitude', 'longitude', 'origem', 'tipos',
        ];
        if (array_diff(array_keys($alteracoes), $campos) !== []) {
            throw new InvalidArgumentException('Campo inválido para correção de endereço.');
        }

        return new self(...array_replace(get_object_vars($this), $alteracoes));
    }

    public function periodosPreferencia(string $tipoId): array
    {
        foreach ($this->tipos as $tipo) {
            if (strcasecmp($tipo['tipoId'], $tipoId) === 0) {
                return PreferenciaTemporal::doVinculo($tipo, 'padrao', $this->inicioEm, $this->fimEm);
            }
        }
        return [];
    }

    public function ehPadrao(string $tipoId, ?DateTimeImmutable $momento = null): bool
    {
        return PreferenciaTemporal::contem($this->periodosPreferencia($tipoId), $momento ?? new DateTimeImmutable());
    }

    public function comPadrao(string $tipoId, bool $padrao, DateTimeImmutable $momento, ?DateTimeImmutable $ate): self
    {
        if ($this->fimEm !== null && ($ate === null || $this->fimEm < $ate)) {
            $ate = $this->fimEm;
        }
        $tipos = $this->tipos;
        foreach ($tipos as &$tipo) {
            if (strcasecmp($tipo['tipoId'], $tipoId) === 0) {
                $tipo['periodosPreferencia'] = PreferenciaTemporal::alterar($this->periodosPreferencia($tipoId), $padrao, $momento, $ate);
                $tipo['padrao'] = $padrao;
            }
        }
        return new self(...array_replace(get_object_vars($this), ['tipos' => $tipos]));
    }

    public function vigenteEm(DateTimeImmutable $momento): bool
    {
        return $this->inicioEm <= $momento && ($this->fimEm === null || $momento < $this->fimEm);
    }

    public function encerrarEm(DateTimeImmutable $fimEm): self
    {
        if ($this->fimEm !== null && $fimEm > $this->fimEm) {
            throw new InvalidArgumentException('A substituição não pode prolongar a vigência anterior.');
        }
        $tipos = $this->tipos;
        foreach ($tipos as &$tipo) {
            $tipo['periodosPreferencia'] = PreferenciaTemporal::alterar($this->periodosPreferencia($tipo['tipoId']), false, $fimEm, null);
        }
        return new self(...array_replace(get_object_vars($this), ['fimEm' => $fimEm, 'tipos' => $tipos]));
    }

    private function identificarLocalidade(Localidade|string|null $localidade, string $nivel): ?string
    {
        if ($localidade === null) {
            return null;
        }
        if ($localidade instanceof Localidade) {
            if ($localidade->nivel !== $nivel || strcasecmp($localidade->contratanteId, $this->contratanteId) !== 0) {
                throw new InvalidArgumentException("A localidade de {$nivel} deve ter o nível e o contratante do endereço.");
            }
            return $localidade->id;
        }

        self::validarUuid($localidade, $nivel);
        return $localidade;
    }

    private static function validarUuid(string $id, string $campo): void
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $id) !== 1) {
            throw new InvalidArgumentException("Identificador de {$campo} inválido.");
        }
    }
}
