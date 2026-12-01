<?php

declare(strict_types=1);

namespace Portal\Core\Confiabilidade;

use Portal\Core\Seguranca\AcessoNegado;
use Portal\Core\Seguranca\ContextoAcesso;

final class ServicoAlteracaoConfiavel
{
    /** @var array<string, RegistroVersionado> */
    private array $registros = [];
    /** @var list<RegistroAuditoria> */
    private array $auditorias = [];
    private \Closure $agora;

    public function __construct(callable $agora)
    {
        $this->agora = \Closure::fromCallable($agora);
    }

    /** @param array<string, mixed> $dados */
    public function criar(string $contratanteId, string $tipo, string $id, array $dados): RegistroVersionado
    {
        $chave = $this->chave($contratanteId, $tipo, $id);

        if (isset($this->registros[$chave])) {
            throw new \InvalidArgumentException('Registro já existe.');
        }

        return $this->registros[$chave] = new RegistroVersionado($contratanteId, $tipo, $id, 1, $dados);
    }

    public function obter(string $contratanteId, string $tipo, string $id): RegistroVersionado
    {
        return $this->registros[$this->chave($contratanteId, $tipo, $id)]
            ?? throw new \InvalidArgumentException('Registro inexistente.');
    }

    /** @param callable(array<string, mixed>): array<string, mixed> $transformar */
    public function alterar(
        ContextoAcesso $contexto,
        string $tipo,
        string $id,
        int $versaoEsperada,
        callable $transformar,
        string $programa,
        string $correlacao,
    ): RegistroVersionado {
        if ($contexto->contratanteId === '') {
            throw new AcessoNegado('Contexto sem contratante.');
        }

        $atual = $this->obter($contexto->contratanteId, $tipo, $id);

        if ($atual->versao !== $versaoEsperada) {
            throw new ConflitoVersao(sprintf('Versão atual %d; recebida %d.', $atual->versao, $versaoEsperada));
        }

        $novosDados = $transformar($atual->dados);
        $novo = new RegistroVersionado(
            $atual->contratanteId,
            $atual->tipo,
            $atual->id,
            $atual->versao + 1,
            $novosDados,
        );
        $auditoria = new RegistroAuditoria(
            $atual->contratanteId,
            $atual->tipo,
            $atual->id,
            $atual->versao,
            $novo->versao,
            $atual->dados,
            $novo->dados,
            $contexto->usuarioId,
            $programa,
            $correlacao,
            (string) ($this->agora)(),
        );

        $this->registros[$this->chave($atual->contratanteId, $tipo, $id)] = $novo;
        $this->auditorias[] = $auditoria;

        return $novo;
    }

    /** @return list<RegistroAuditoria> */
    public function auditoria(string $contratanteId, string $tipo, string $id): array
    {
        return array_values(array_filter(
            $this->auditorias,
            static fn (RegistroAuditoria $registro): bool => $registro->contratanteId === $contratanteId
                && $registro->tipo === $tipo
                && $registro->registroId === $id,
        ));
    }

    private function chave(string $contratanteId, string $tipo, string $id): string
    {
        return $contratanteId . '|' . $tipo . '|' . $id;
    }
}

