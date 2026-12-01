<?php

declare(strict_types=1);

namespace Portal\Core\Sincronizacao;

use Portal\Core\Seguranca\AcessoNegado;
use Portal\Core\Seguranca\ContextoAcesso;

final class ServicoSincronizacao
{
    /** @var array<string, RegistroSincronizado> */
    private array $registros = [];
    /** @var list<AlteracaoSincronizacao> */
    private array $alteracoes = [];
    /** @var array<string, array{hash: string, resultado: ResultadoOperacaoOffline}> */
    private array $operacoes = [];
    private int $sequencia = 0;

    /** @param array<string, mixed> $dados @param list<string> $usuariosPermitidos */
    public function definirRegistro(
        string $contratanteId,
        string $entidade,
        string $id,
        array $dados,
        array $usuariosPermitidos,
    ): RegistroSincronizado {
        $chave = $this->chaveRegistro($contratanteId, $entidade, $id);
        $versao = ($this->registros[$chave]->versao ?? 0) + 1;
        $registro = new RegistroSincronizado(
            $contratanteId,
            $entidade,
            $id,
            $versao,
            $dados,
            array_values(array_unique($usuariosPermitidos)),
        );
        $this->registros[$chave] = $registro;
        $this->registrarAlteracao($registro, false, $registro->usuariosPermitidos);

        return $registro;
    }

    public function obter(string $contratanteId, string $entidade, string $id): RegistroSincronizado
    {
        return $this->registros[$this->chaveRegistro($contratanteId, $entidade, $id)]
            ?? throw new \InvalidArgumentException('Registro sincronizado inexistente.');
    }

    public function receber(ContextoAcesso $contexto, OperacaoOffline $operacao): ResultadoOperacaoOffline
    {
        if ($contexto->contratanteId !== $operacao->contratanteId || $contexto->usuarioId !== $operacao->usuarioId) {
            throw new AcessoNegado('Operação offline fora do contexto autorizado.');
        }

        $chaveOperacao = $contexto->contratanteId . '|' . $contexto->usuarioId . '|' . $operacao->id;
        $hash = hash('sha256', serialize($operacao));
        $anterior = $this->operacoes[$chaveOperacao] ?? null;

        if ($anterior !== null) {
            if (!hash_equals($anterior['hash'], $hash)) {
                throw new \InvalidArgumentException('Operação offline repetida com conteúdo diferente.');
            }
            return $anterior['resultado'];
        }

        $chaveRegistro = $this->chaveRegistro($operacao->contratanteId, $operacao->entidade, $operacao->registroId);
        $atual = $this->registros[$chaveRegistro] ?? null;

        if ($operacao->tipo !== 'criar') {
            if ($atual === null || !in_array($contexto->usuarioId, $atual->usuariosPermitidos, true)) {
                throw new AcessoNegado('Registro não autorizado.');
            }

            if ($atual->versao !== $operacao->versaoBase) {
                $resultado = new ResultadoOperacaoOffline(
                    $operacao->id,
                    'conflito',
                    $atual->versao,
                    $atual->dados,
                );
                $this->operacoes[$chaveOperacao] = ['hash' => $hash, 'resultado' => $resultado];
                return $resultado;
            }
        }

        $usuarios = $atual?->usuariosPermitidos ?? [$contexto->usuarioId];
        $versao = ($atual?->versao ?? 0) + 1;
        $excluido = $operacao->tipo === 'excluir';
        $registro = new RegistroSincronizado(
            $operacao->contratanteId,
            $operacao->entidade,
            $operacao->registroId,
            $versao,
            $excluido ? [] : $operacao->dados,
            $usuarios,
            $excluido,
        );
        $this->registros[$chaveRegistro] = $registro;
        $this->registrarAlteracao($registro, $excluido, $usuarios);
        $resultado = new ResultadoOperacaoOffline($operacao->id, 'aplicada', $versao, $registro->dados);
        $this->operacoes[$chaveOperacao] = ['hash' => $hash, 'resultado' => $resultado];

        return $resultado;
    }

    public function delta(ContextoAcesso $contexto, int $cursor): LoteDelta
    {
        $alteracoes = array_values(array_filter(
            $this->alteracoes,
            static fn (AlteracaoSincronizacao $alteracao): bool => $alteracao->sequencia > $cursor
                && $alteracao->contratanteId === $contexto->contratanteId
                && in_array($contexto->usuarioId, $alteracao->destinatarios, true),
        ));

        return new LoteDelta($this->sequencia, $alteracoes);
    }

    public function revogarAcesso(
        string $contratanteId,
        string $usuarioId,
        string $entidade,
        string $registroId,
    ): void {
        $chave = $this->chaveRegistro($contratanteId, $entidade, $registroId);
        $registro = $this->registros[$chave] ?? throw new \InvalidArgumentException('Registro inexistente.');
        $usuarios = array_values(array_filter(
            $registro->usuariosPermitidos,
            static fn (string $id): bool => $id !== $usuarioId,
        ));
        $this->registros[$chave] = new RegistroSincronizado(
            $registro->contratanteId,
            $registro->entidade,
            $registro->id,
            $registro->versao,
            $registro->dados,
            $usuarios,
            $registro->excluido,
        );
        $this->alteracoes[] = new AlteracaoSincronizacao(
            ++$this->sequencia,
            $contratanteId,
            $entidade,
            $registroId,
            $registro->versao,
            [],
            true,
            [$usuarioId],
        );
    }

    /** @param list<string> $destinatarios */
    private function registrarAlteracao(RegistroSincronizado $registro, bool $excluido, array $destinatarios): void
    {
        $this->alteracoes[] = new AlteracaoSincronizacao(
            ++$this->sequencia,
            $registro->contratanteId,
            $registro->entidade,
            $registro->id,
            $registro->versao,
            $registro->dados,
            $excluido,
            $destinatarios,
        );
    }

    private function chaveRegistro(string $contratanteId, string $entidade, string $id): string
    {
        return $contratanteId . '|' . $entidade . '|' . $id;
    }
}

