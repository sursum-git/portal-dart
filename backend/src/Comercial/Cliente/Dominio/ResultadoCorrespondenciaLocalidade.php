<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

final readonly class ResultadoCorrespondenciaLocalidade
{
    public const string ENCONTRADO = 'encontrado';
    public const string NAO_ENCONTRADO = 'nao_encontrado';
    public const string AMBIGUO = 'ambiguo';

    /** @param list<string> $candidatos */
    private function __construct(
        private string $situacao,
        private ?string $localidadeId,
        private array $candidatos,
    ) {
    }

    public static function encontrado(string $localidadeId): self
    {
        return new self(self::ENCONTRADO, $localidadeId, []);
    }

    public static function naoEncontrado(): self
    {
        return new self(self::NAO_ENCONTRADO, null, []);
    }

    /** @param list<string> $candidatos */
    public static function ambiguo(array $candidatos): self
    {
        $candidatos = array_values(array_unique($candidatos));
        if (count($candidatos) < 2) {
            throw new \InvalidArgumentException('Correspondência ambígua exige ao menos dois candidatos.');
        }

        return new self(self::AMBIGUO, null, $candidatos);
    }

    public function situacao(): string
    {
        return $this->situacao;
    }

    public function localidadeId(): ?string
    {
        return $this->localidadeId;
    }

    /** @return list<string> */
    public function candidatos(): array
    {
        return $this->candidatos;
    }
}
