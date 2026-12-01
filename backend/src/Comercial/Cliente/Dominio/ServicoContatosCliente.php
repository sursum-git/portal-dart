<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

use DateTimeImmutable;
use InvalidArgumentException;

final class ServicoContatosCliente
{
    /**
     * @param list<ContatoCliente> $contatos
     * @return list<ContatoCliente>
     */
    public function destinatarios(
        array $contatos,
        string $tipoContatoId,
        bool $somentePrincipal = false,
        ?DateTimeImmutable $momento = null,
    ): array {
        $momento ??= new DateTimeImmutable();
        $this->validarGrupo($contatos);
        $destinatarios = array_values(array_filter(
            $contatos,
            static fn (ContatoCliente $contato): bool =>
                $contato->vigenteEm($momento) && $contato->possuiTipo($tipoContatoId),
        ));

        if (!$somentePrincipal) {
            return $destinatarios;
        }

        $principais = array_values(array_filter(
            $destinatarios,
            static fn (ContatoCliente $contato): bool => $contato->ehPrincipal($tipoContatoId, $momento),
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
    public function definirPrincipal(
        array $contatos,
        string $contatoId,
        string $tipoContatoId,
        ?DateTimeImmutable $momento = null,
    ): array {
        $momento ??= new DateTimeImmutable();
        $this->validarGrupo($contatos);
        $alvo = null;
        foreach ($contatos as $contato) {
            if (strcasecmp($contato->id, $contatoId) === 0) {
                if (!$contato->possuiTipo($tipoContatoId)) {
                    throw new InvalidArgumentException('O contato principal deve possuir a finalidade informada.');
                }
                if (!$contato->vigenteEm($momento)) {
                    throw new InvalidArgumentException('O contato principal deve estar vigente no momento informado.');
                }
                $alvo = $contato;
            }
        }
        if ($alvo === null) {
            throw new InvalidArgumentException('O contato escolhido não pertence ao grupo informado.');
        }

        $ate = PreferenciaTemporal::fimDaEscolha($contatos, $tipoContatoId, $momento, $alvo->fimEm);
        foreach ($contatos as $indice => $contato) {
            if ($contato->vigenteEm($momento) && $contato->possuiTipo($tipoContatoId)) {
                $contatos[$indice] = $contato->comPrincipal(
                    $tipoContatoId,
                    strcasecmp($contato->id, $contatoId) === 0,
                    $momento,
                    $ate,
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
