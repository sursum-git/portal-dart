<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

final readonly class ResultadoCorrespondenciaLocalidade
{
    public string $situacao;
    public ?Localidade $localidade;

    /** @var list<Localidade> */
    public array $candidatos;

    public function __construct(Localidade ...$candidatos)
    {
        $this->candidatos = array_values($candidatos);
        $this->situacao = match (count($candidatos)) {
            0 => 'nao_encontrado',
            1 => 'encontrado',
            default => 'ambiguo',
        };
        $this->localidade = $this->situacao === 'encontrado' ? $this->candidatos[0] : null;
    }
}
