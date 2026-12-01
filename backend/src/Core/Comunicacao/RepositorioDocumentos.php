<?php

declare(strict_types=1);

namespace Portal\Core\Comunicacao;

use Portal\Core\Seguranca\AcessoNegado;
use Portal\Core\Seguranca\ContextoAcesso;

final class RepositorioDocumentos
{
    /** @var array<string, Documento> */
    private array $documentos = [];

    /** @param list<string> $setores @param list<string> $usuarios */
    public function adicionar(
        ContextoAcesso $contexto,
        string $id,
        string $nome,
        string $chaveArmazenamento,
        string $hash,
        array $setores,
        array $usuarios,
    ): Documento {
        if (isset($this->documentos[$id]) || ($setores === [] && $usuarios === [])) {
            throw new \InvalidArgumentException('Documento duplicado ou sem público.');
        }
        return $this->documentos[$id] = new Documento(
            $id,
            $contexto->contratanteId,
            $nome,
            $chaveArmazenamento,
            $hash,
            array_values(array_unique($setores)),
            array_values(array_unique($usuarios)),
        );
    }

    /** @param list<string> $setoresDoUsuario */
    public function obter(ContextoAcesso $contexto, array $setoresDoUsuario, string $id): Documento
    {
        $documento = $this->documentos[$id] ?? null;
        if ($documento === null
            || $documento->contratanteId !== $contexto->contratanteId
            || (array_intersect($documento->setores, $setoresDoUsuario) === []
                && !in_array($contexto->usuarioId, $documento->usuarios, true))) {
            throw new AcessoNegado('Documento não autorizado.');
        }
        return $documento;
    }
}

