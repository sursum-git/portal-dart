<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

use InvalidArgumentException;

final class ServicoContatosCliente
{
    /**
     * @param list<ContatoCliente> $contatos
     * @return list<ContatoCliente>
     */
    public function destinatarios(array $contatos, string $tipoContatoId, bool $somentePrincipal = false): array
    {
        $this->validarGrupo($contatos);
        $destinatarios = array_values(array_filter(
            $contatos,
            static fn (ContatoCliente $contato): bool =>
                $contato->vigenteEm() && $contato->possuiTipo($tipoContatoId),
        ));

        if (!$somentePrincipal) {
            return $destinatarios;
        }

        $principais = array_values(array_filter(
            $destinatarios,
            static fn (ContatoCliente $contato): bool => $contato->ehPrincipal($tipoContatoId),
        ));
        if (count($principais) !== 1) {
            throw new InvalidArgumentException('A finalidade deve possuir exatamente um contato principal vigente.');
        }

        return $principais;
    }

    /**
     * @param list<ContatoCliente> $contatos
     * @return list<ContatoCliente>
     */
    public function definirPrincipal(array $contatos, string $contatoId, string $tipoContatoId): array
    {
        $this->validarGrupo($contatos);
        $alvoEncontrado = false;
        foreach ($contatos as $contato) {
            if (strcasecmp($contato->id, $contatoId) === 0) {
                if (!$contato->possuiTipo($tipoContatoId)) {
                    throw new InvalidArgumentException('O contato principal deve possuir a finalidade informada.');
                }
                $alvoEncontrado = true;
            }
        }
        if (!$alvoEncontrado) {
            throw new InvalidArgumentException('O contato escolhido não pertence ao grupo informado.');
        }

        foreach ($contatos as $indice => $contato) {
            if ($contato->possuiTipo($tipoContatoId)) {
                $contatos[$indice] = $contato->comPrincipal(
                    $tipoContatoId,
                    strcasecmp($contato->id, $contatoId) === 0,
                );
            }
        }

        return array_values($contatos);
    }

    /** @param array<string, mixed> $alteracoes */
    public function corrigir(ContatoCliente $contato, array $alteracoes): ContatoCliente
    {
        return $contato->corrigir($alteracoes);
    }

    /** @return array{ContatoCliente, ContatoCliente} */
    public function substituir(ContatoCliente $anterior, ContatoCliente $novo): array
    {
        if (strcasecmp($anterior->contratanteId, $novo->contratanteId) !== 0
            || strcasecmp($anterior->clienteId, $novo->clienteId) !== 0) {
            throw new InvalidArgumentException('A substituição exige o mesmo contratante e Cliente.');
        }
        if (strcasecmp($anterior->id, $novo->id) === 0) {
            throw new InvalidArgumentException('A substituição exige um novo identificador de contato.');
        }

        return [$anterior->encerrarEm($novo->inicioEm), $novo];
    }

    /** @param list<ContatoCliente> $contatos */
    private function validarGrupo(array $contatos): void
    {
        $titular = null;
        $ids = [];
        foreach ($contatos as $contato) {
            if (!$contato instanceof ContatoCliente) {
                throw new InvalidArgumentException('Grupo de contatos inválido.');
            }
            $dono = [strtolower($contato->contratanteId), strtolower($contato->clienteId)];
            $titular ??= $dono;
            if ($dono !== $titular) {
                throw new InvalidArgumentException('Os contatos devem pertencer ao mesmo contratante e Cliente.');
            }
            $id = strtolower($contato->id);
            if (isset($ids[$id])) {
                throw new InvalidArgumentException('O grupo não pode repetir o mesmo contato.');
            }
            $ids[$id] = true;
        }
    }
}
