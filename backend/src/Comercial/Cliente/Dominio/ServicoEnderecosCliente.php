<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

use InvalidArgumentException;

final class ServicoEnderecosCliente
{
    /** @var array<string, list<Localidade>> */
    private array $porNome = [];

    /** @var array<string, array<string, array<string, Localidade>>> */
    private array $porCodigo = [];

    /**
     * @param list<Localidade> $catalogo Localidades do contratante no escopo da busca.
     * @param list<array{origem: string, codigoExterno: string, localidadeId: string}> $equivalencias
     */
    public function __construct(array $catalogo = [], array $equivalencias = [])
    {
        $porId = [];
        $contratanteId = null;
        foreach ($catalogo as $localidade) {
            $contratanteId ??= $localidade->contratanteId;
            if (strcasecmp($contratanteId, $localidade->contratanteId) !== 0) {
                throw new InvalidArgumentException('O catálogo deve pertencer a um único contratante.');
            }
            $id = strtolower($localidade->id);
            if (isset($porId[$id])) {
                throw new InvalidArgumentException('Localidade duplicada no catálogo.');
            }
            $porId[$id] = $localidade;
            $this->porNome[$localidade->nomeNormalizado][] = $localidade;
        }

        foreach ($equivalencias as $equivalencia) {
            $id = strtolower($equivalencia['localidadeId']);
            if (!isset($porId[$id])) {
                throw new InvalidArgumentException('A equivalência exige uma localidade do catálogo.');
            }
            $this->porCodigo[$equivalencia['origem']][$equivalencia['codigoExterno']][$id] = $porId[$id];
        }
    }

    public function corresponderLocalidade(string $origem, string $codigoExterno, string $nome): ResultadoCorrespondenciaLocalidade
    {
        $candidatos = $this->porCodigo[$origem][$codigoExterno]
            ?? $this->porNome[NormalizadorLocalidade::normalizar($nome)]
            ?? [];

        return new ResultadoCorrespondenciaLocalidade(...$candidatos);
    }

    /**
     * @param array<array{contratanteId: string, clienteId: string, enderecoId: string, tipoId: string, padrao: bool}> $vinculos
     * @return array<array{contratanteId: string, clienteId: string, enderecoId: string, tipoId: string, padrao: bool}>
     */
    public function definirPadrao(array $vinculos, string $enderecoId, string $tipoId): array
    {
        $titular = null;
        $selecionados = 0;
        foreach ($vinculos as $indice => $vinculo) {
            $dono = [strtolower($vinculo['contratanteId']), strtolower($vinculo['clienteId'])];
            $titular ??= $dono;
            if ($dono !== $titular) {
                throw new InvalidArgumentException('Os vínculos devem pertencer ao mesmo contratante e Cliente.');
            }
            if (strcasecmp($vinculo['tipoId'], $tipoId) === 0) {
                $padrao = strcasecmp($vinculo['enderecoId'], $enderecoId) === 0;
                $vinculos[$indice]['padrao'] = $padrao;
                if ($padrao) {
                    $selecionados++;
                }
            }
        }
        if ($selecionados !== 1) {
            throw new InvalidArgumentException('Selecione exatamente um vínculo existente entre o endereço e o tipo.');
        }

        return $vinculos;
    }

    /** @param array<string, mixed> $alteracoes */
    public function corrigir(EnderecoCliente $endereco, array $alteracoes): EnderecoCliente
    {
        return $endereco->corrigir($alteracoes);
    }

    /** @return array{EnderecoCliente, EnderecoCliente} */
    public function substituir(EnderecoCliente $anterior, EnderecoCliente $novo): array
    {
        if (strcasecmp($anterior->contratanteId, $novo->contratanteId) !== 0
            || strcasecmp($anterior->clienteId, $novo->clienteId) !== 0) {
            throw new InvalidArgumentException('A substituição exige o mesmo contratante e Cliente.');
        }
        if (strcasecmp($anterior->id, $novo->id) === 0) {
            throw new InvalidArgumentException('A substituição exige um novo identificador de endereço.');
        }

        return [$anterior->encerrarEm($novo->inicioEm), $novo];
    }
}
