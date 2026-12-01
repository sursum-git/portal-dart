<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

final readonly class EnderecoCliente
{
    private function __construct(
        private string $id,
        private string $contratanteId,
        private string $clienteId,
        private string $paisId,
        private ?string $estadoId,
        private ?string $cidadeId,
        private ?string $bairroId,
        private ?string $cep,
        private string $logradouro,
        private ?string $numero,
        private ?string $complemento,
        private bool $semNumero,
        private bool $cepGenerico,
        private ?float $latitude,
        private ?float $longitude,
        private \DateTimeImmutable $inicioEm,
        private ?\DateTimeImmutable $fimEm,
        private string $origem,
    ) {
    }

    public static function criar(
        string $id,
        string $contratanteId,
        string $clienteId,
        string $paisId,
        ?string $estadoId,
        ?string $cidadeId,
        ?string $bairroId,
        ?string $cep,
        string $logradouro,
        ?string $numero,
        ?string $complemento,
        bool $semNumero,
        bool $cepGenerico,
        ?float $latitude,
        ?float $longitude,
        \DateTimeImmutable $inicioEm,
        ?\DateTimeImmutable $fimEm,
        string $origem,
    ): self {
        foreach ([
            'endereço' => $id,
            'contratante' => $contratanteId,
            'Cliente' => $clienteId,
            'país' => $paisId,
        ] as $campo => $valor) {
            self::validarUuid($valor, $campo);
        }
        foreach (['estado' => $estadoId, 'cidade' => $cidadeId, 'bairro' => $bairroId] as $campo => $valor) {
            if ($valor !== null) {
                self::validarUuid($valor, $campo);
            }
        }
        if ($cidadeId !== null && $estadoId === null) {
            throw new \InvalidArgumentException('Cidade exige estado.');
        }
        if ($bairroId !== null && $cidadeId === null) {
            throw new \InvalidArgumentException('Bairro exige cidade.');
        }
        if ($fimEm !== null && $fimEm <= $inicioEm) {
            throw new \InvalidArgumentException('Fim da vigência deve ser posterior ao início.');
        }
        if ($latitude !== null && ($latitude < -90 || $latitude > 90)) {
            throw new \InvalidArgumentException('Latitude deve ficar entre -90 e 90.');
        }
        if ($longitude !== null && ($longitude < -180 || $longitude > 180)) {
            throw new \InvalidArgumentException('Longitude deve ficar entre -180 e 180.');
        }

        $logradouro = self::textoObrigatorio($logradouro, 'Logradouro');
        $origem = self::textoObrigatorio($origem, 'Origem');
        $numero = $semNumero ? null : self::textoOpcional($numero);

        return new self(
            $id,
            $contratanteId,
            $clienteId,
            $paisId,
            $estadoId,
            $cidadeId,
            $bairroId,
            self::valorAlfanumericoOpcional($cep),
            $logradouro,
            $numero,
            self::textoOpcional($complemento),
            $semNumero,
            $cepGenerico,
            $latitude,
            $longitude,
            $inicioEm,
            $fimEm,
            $origem,
        );
    }

    public function id(): string { return $this->id; }
    public function contratanteId(): string { return $this->contratanteId; }
    public function clienteId(): string { return $this->clienteId; }
    public function paisId(): string { return $this->paisId; }
    public function estadoId(): ?string { return $this->estadoId; }
    public function cidadeId(): ?string { return $this->cidadeId; }
    public function bairroId(): ?string { return $this->bairroId; }
    public function cep(): ?string { return $this->cep; }
    public function logradouro(): string { return $this->logradouro; }
    public function numero(): ?string { return $this->numero; }
    public function complemento(): ?string { return $this->complemento; }
    public function semNumero(): bool { return $this->semNumero; }
    public function cepGenerico(): bool { return $this->cepGenerico; }
    public function latitude(): ?float { return $this->latitude; }
    public function longitude(): ?float { return $this->longitude; }
    public function inicioEm(): \DateTimeImmutable { return $this->inicioEm; }
    public function fimEm(): ?\DateTimeImmutable { return $this->fimEm; }
    public function origem(): string { return $this->origem; }

    /** @param array<string, mixed> $dados */
    public function corrigir(array $dados): self
    {
        $valor = static fn (string $campo, mixed $atual): mixed =>
            array_key_exists($campo, $dados) ? $dados[$campo] : $atual;

        return self::criar(
            id: $this->id,
            contratanteId: $this->contratanteId,
            clienteId: $this->clienteId,
            paisId: $valor('paisId', $this->paisId),
            estadoId: $valor('estadoId', $this->estadoId),
            cidadeId: $valor('cidadeId', $this->cidadeId),
            bairroId: $valor('bairroId', $this->bairroId),
            cep: $valor('cep', $this->cep),
            logradouro: $valor('logradouro', $this->logradouro),
            numero: $valor('numero', $this->numero),
            complemento: $valor('complemento', $this->complemento),
            semNumero: $valor('semNumero', $this->semNumero),
            cepGenerico: $valor('cepGenerico', $this->cepGenerico),
            latitude: $valor('latitude', $this->latitude),
            longitude: $valor('longitude', $this->longitude),
            inicioEm: $this->inicioEm,
            fimEm: $this->fimEm,
            origem: $this->origem,
        );
    }

    public function mesmoEscopo(self $outro): bool
    {
        return $this->contratanteId === $outro->contratanteId && $this->clienteId === $outro->clienteId;
    }

    public function encerrarEm(\DateTimeImmutable $fimEm): self
    {
        if ($fimEm <= $this->inicioEm) {
            throw new \InvalidArgumentException('Fim da vigência deve ser posterior ao início.');
        }
        if ($this->fimEm !== null && $this->fimEm < $fimEm) {
            throw new \InvalidArgumentException('Endereço anterior não está vigente até o início do sucessor.');
        }

        return self::criar(
            id: $this->id,
            contratanteId: $this->contratanteId,
            clienteId: $this->clienteId,
            paisId: $this->paisId,
            estadoId: $this->estadoId,
            cidadeId: $this->cidadeId,
            bairroId: $this->bairroId,
            cep: $this->cep,
            logradouro: $this->logradouro,
            numero: $this->numero,
            complemento: $this->complemento,
            semNumero: $this->semNumero,
            cepGenerico: $this->cepGenerico,
            latitude: $this->latitude,
            longitude: $this->longitude,
            inicioEm: $this->inicioEm,
            fimEm: $fimEm,
            origem: $this->origem,
        );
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

    private static function valorAlfanumericoOpcional(?string $valor): ?string
    {
        $valor = self::textoOpcional($valor);
        if ($valor === null) {
            return null;
        }
        $normalizado = preg_replace('/[^\p{L}\p{N}]/u', '', $valor);

        return is_string($normalizado) && $normalizado !== '' ? $normalizado : null;
    }
}
