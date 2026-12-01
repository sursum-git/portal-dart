<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

use InvalidArgumentException;

final class ServicoDocumentosCliente
{
    public function corrigir(DocumentoCliente $documento, string $valor): DocumentoCliente
    {
        return $documento->comValor($valor);
    }

    /** @return array{DocumentoCliente, DocumentoCliente} */
    public function substituir(DocumentoCliente $anterior, DocumentoCliente $novo): array
    {
        if ($this->chaveVinculo($anterior) !== $this->chaveVinculo($novo)) {
            throw new InvalidArgumentException('A substituição exige o mesmo contratante, Cliente e tipo de documento.');
        }

        if (strcasecmp($anterior->id(), $novo->id()) === 0) {
            throw new InvalidArgumentException('A substituição exige documentos com identificadores distintos.');
        }

        $inicioNovo = $novo->inicioEm();
        if ($inicioNovo <= $anterior->inicioEm()) {
            throw new InvalidArgumentException('O início do novo documento deve ser posterior ao início do anterior.');
        }

        $fimAnterior = $anterior->fimEm();
        if ($fimAnterior !== null && $fimAnterior < $inicioNovo) {
            throw new InvalidArgumentException('Para substituir, o documento anterior deve estar vigente até o início do novo.');
        }

        return [$anterior->encerrarEm($inicioNovo), $novo];
    }

    public function valorEfetivo(?DocumentoCliente $documento, TipoDocumento $tipo): ?string
    {
        return $documento?->valorPuro() ?? $tipo->valorPadrao();
    }

    public function formatarExibicao(string $valor, TipoDocumento $tipo): string
    {
        return $tipo->formatarValor($valor);
    }

    public function formatarIntegracao(string $valor, TipoDocumento $tipo): string
    {
        return $tipo->enviarComMascara()
            ? $tipo->formatarValor($valor)
            : $tipo->normalizarValor($valor);
    }

    /** @param iterable<DocumentoCliente> $documentos */
    public function validarVigencias(iterable $documentos): void
    {
        $porVinculo = [];
        foreach ($documentos as $documento) {
            $porVinculo[$this->chaveVinculo($documento)][] = $documento;
        }

        foreach ($porVinculo as $grupo) {
            usort(
                $grupo,
                static fn (DocumentoCliente $primeiro, DocumentoCliente $segundo): int => $primeiro->inicioEm() <=> $segundo->inicioEm(),
            );

            for ($indice = 1, $total = count($grupo); $indice < $total; $indice++) {
                $fimAnterior = $grupo[$indice - 1]->fimEm();
                if ($fimAnterior === null || $fimAnterior > $grupo[$indice]->inicioEm()) {
                    throw new PeriodoSobreposto('Vigência sobreposta para documentos do mesmo contratante, Cliente e tipo.');
                }
            }
        }
    }

    private function chaveVinculo(DocumentoCliente $documento): string
    {
        return strtolower(implode(':', [$documento->contratanteId(), $documento->clienteId(), $documento->tipo()->id()]));
    }
}
