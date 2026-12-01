<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

final class ServicoEnderecosCliente
{
    /** @var list<Localidade> */
    private array $localidades;

    /** @var list<array{origem: string, codigoExterno?: string, nomeExterno?: string, localidadeId: string}> */
    private array $equivalencias;

    /**
     * @param list<Localidade> $localidades
     * @param list<array{origem: string, codigoExterno?: string, nomeExterno?: string, localidadeId: string}> $equivalencias
     */
    public function __construct(
        private readonly NormalizadorLocalidade $normalizador,
        array $localidades = [],
        array $equivalencias = [],
    ) {
        foreach ($localidades as $localidade) {
            if (!$localidade instanceof Localidade) {
                throw new \InvalidArgumentException('Catálogo contém item que não é localidade.');
            }
        }
        $this->localidades = array_values($localidades);
        $this->equivalencias = array_values($equivalencias);
    }

    public function corresponderLocalidade(
        string $origem,
        string $codigoExterno,
        string $nome,
    ): ResultadoCorrespondenciaLocalidade {
        $origem = trim($origem);
        $codigoExterno = trim($codigoExterno);
        if ($origem === '') {
            throw new \InvalidArgumentException('Origem da localidade é obrigatória.');
        }

        if ($codigoExterno !== '') {
            $porCodigo = $this->candidatosEquivalencia($origem, $codigoExterno, null);
            if ($porCodigo !== []) {
                return $this->resultado($porCodigo);
            }
        }

        $nomeNormalizado = $this->normalizador->normalizar($nome);
        $porEquivalencia = $this->candidatosEquivalencia($origem, null, $nomeNormalizado);
        if ($porEquivalencia !== []) {
            return $this->resultado($porEquivalencia);
        }

        $candidatos = [];
        foreach ($this->localidades as $localidade) {
            if ($localidade->ativa() && $localidade->nomeNormalizado() === $nomeNormalizado) {
                $candidatos[] = $localidade->id();
            }
        }

        return $this->resultado($candidatos);
    }

    /**
     * @param list<array{enderecoId: string, tipoId: string, padrao: bool}> $vinculos
     * @return list<array{enderecoId: string, tipoId: string, padrao: bool}>
     */
    public function definirPadrao(array $vinculos, string $enderecoId, string $tipoId): array
    {
        $encontrado = false;
        $resultado = [];
        foreach ($vinculos as $vinculo) {
            foreach (['enderecoId', 'tipoId', 'padrao'] as $campo) {
                if (!array_key_exists($campo, $vinculo)) {
                    throw new \InvalidArgumentException("Vínculo de endereço sem {$campo}.");
                }
            }

            if ($vinculo['tipoId'] === $tipoId) {
                $vinculo['padrao'] = $vinculo['enderecoId'] === $enderecoId;
                $encontrado = $encontrado || $vinculo['padrao'];
            }
            $resultado[] = $vinculo;
        }
        if (!$encontrado) {
            throw new \InvalidArgumentException('Endereço não possui vínculo com o tipo informado.');
        }

        return $resultado;
    }

    /** @param array<string, mixed> $dados */
    public function corrigir(EnderecoCliente $endereco, array $dados): EnderecoCliente
    {
        return $endereco->corrigir($dados);
    }

    /** @return array{EnderecoCliente, EnderecoCliente} */
    public function substituir(EnderecoCliente $anterior, EnderecoCliente $novo): array
    {
        if (!$anterior->mesmoEscopo($novo)) {
            throw new \InvalidArgumentException('Substituição exige endereços do mesmo Cliente.');
        }
        if ($anterior->id() === $novo->id()) {
            throw new \InvalidArgumentException('Substituição deve criar outra identidade de endereço.');
        }
        if ($novo->inicioEm() <= $anterior->inicioEm()) {
            throw new \InvalidArgumentException('Novo endereço deve iniciar depois do anterior.');
        }

        return [$anterior->encerrarEm($novo->inicioEm()), $novo];
    }

    /** @return list<string> */
    private function candidatosEquivalencia(string $origem, ?string $codigo, ?string $nomeNormalizado): array
    {
        $idsAtivos = [];
        foreach ($this->localidades as $localidade) {
            if ($localidade->ativa()) {
                $idsAtivos[$localidade->id()] = true;
            }
        }

        $candidatos = [];
        foreach ($this->equivalencias as $equivalencia) {
            if (($equivalencia['origem'] ?? null) !== $origem
                || !isset($idsAtivos[$equivalencia['localidadeId'] ?? ''])
            ) {
                continue;
            }
            $corresponde = $codigo !== null
                ? trim((string) ($equivalencia['codigoExterno'] ?? '')) === $codigo
                : isset($equivalencia['nomeExterno'])
                    && $this->normalizador->normalizar((string) $equivalencia['nomeExterno']) === $nomeNormalizado;
            if ($corresponde) {
                $candidatos[] = $equivalencia['localidadeId'];
            }
        }

        return array_values(array_unique($candidatos));
    }

    /** @param list<string> $candidatos */
    private function resultado(array $candidatos): ResultadoCorrespondenciaLocalidade
    {
        $candidatos = array_values(array_unique($candidatos));

        return match (count($candidatos)) {
            0 => ResultadoCorrespondenciaLocalidade::naoEncontrado(),
            1 => ResultadoCorrespondenciaLocalidade::encontrado($candidatos[0]),
            default => ResultadoCorrespondenciaLocalidade::ambiguo($candidatos),
        };
    }
}
