<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

use InvalidArgumentException;

final readonly class AplicativoComunicacao
{
    public string $id;
    public string $contratanteId;
    public string $codigo;
    public string $nome;
    public bool $ativo;

    public function __construct(
        string $id,
        string $contratanteId,
        string $codigo,
        string $nome,
        bool $ativo,
    ) {
        self::validarUuid($id, 'aplicativo de comunicação');
        self::validarUuid($contratanteId, 'contratante');
        $codigo = trim($codigo);
        $nome = trim($nome);
        if ($codigo === '' || $nome === '') {
            throw new InvalidArgumentException('Código e nome do aplicativo de comunicação são obrigatórios.');
        }

        $this->id = $id;
        $this->contratanteId = $contratanteId;
        $this->codigo = $codigo;
        $this->nome = $nome;
        $this->ativo = $ativo;
    }

    private static function validarUuid(string $id, string $campo): void
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $id) !== 1) {
            throw new InvalidArgumentException("Identificador de {$campo} inválido.");
        }
    }
}
