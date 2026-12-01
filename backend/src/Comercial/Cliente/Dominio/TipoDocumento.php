<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

final readonly class TipoDocumento
{
    private function __construct(
        private string $id,
        private string $contratanteId,
        private string $codigo,
        private string $nome,
        private ?string $mascara,
        private bool $enviarComMascara,
        private ?string $valorPadrao,
        private bool $ativo,
    ) {
    }

    public static function criar(
        string $id,
        string $contratanteId,
        string $codigo,
        string $nome,
        ?string $mascara = null,
        bool $enviarComMascara = false,
        ?string $valorPadrao = null,
        bool $ativo = true,
    ): self {
        foreach (['tipo de documento' => $id, 'contratante' => $contratanteId] as $campo => $identificador) {
            if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $identificador) !== 1) {
                throw new \InvalidArgumentException("Identificador de {$campo} inválido.");
            }
        }

        return new self($id, $contratanteId, $codigo, $nome, $mascara, $enviarComMascara, $valorPadrao, $ativo);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function contratanteId(): string
    {
        return $this->contratanteId;
    }

    public function codigo(): string
    {
        return $this->codigo;
    }

    public function nome(): string
    {
        return $this->nome;
    }

    public function mascara(): ?string
    {
        return $this->mascara;
    }

    public function enviarComMascara(): bool
    {
        return $this->enviarComMascara;
    }

    public function valorPadrao(): ?string
    {
        return $this->valorPadrao;
    }

    public function ativo(): bool
    {
        return $this->ativo;
    }

    public function normalizarValor(string $valor): string
    {
        if ($this->mascara === null || !str_contains($this->mascara, '#')) {
            return $valor;
        }

        $padrao = str_replace('\#', '(.)', preg_quote($this->mascara, '~'));
        if (preg_match('~\A' . $padrao . '\z~us', $valor, $partes) !== 1) {
            return $valor;
        }

        return implode('', array_slice($partes, 1));
    }

    public function formatarValor(string $valor): string
    {
        if ($this->mascara === null || !str_contains($this->mascara, '#')) {
            return $valor;
        }

        $partes = explode('#', $this->mascara);
        $caracteres = preg_split('//u', $this->normalizarValor($valor), -1, PREG_SPLIT_NO_EMPTY);
        if ($caracteres === false || count($caracteres) !== count($partes) - 1) {
            return $valor;
        }

        $formatado = $partes[0];
        foreach ($caracteres as $indice => $caractere) {
            $formatado .= $caractere . $partes[$indice + 1];
        }

        return $formatado;
    }
}
