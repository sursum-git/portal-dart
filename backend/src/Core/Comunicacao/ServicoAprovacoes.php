<?php

declare(strict_types=1);

namespace Portal\Core\Comunicacao;

use Portal\Core\Seguranca\AcessoNegado;

final class ServicoAprovacoes
{
    /** @var array<string, SolicitacaoAprovacao> */
    private array $solicitacoes = [];

    /** @param list<string> $aprovadores */
    public function solicitar(
        string $contratanteId,
        string $id,
        string $tipo,
        string $registroId,
        int $versao,
        array $aprovadores,
    ): SolicitacaoAprovacao {
        $chave = $this->chave($contratanteId, $id);
        if (isset($this->solicitacoes[$chave]) || $aprovadores === []) {
            throw new \InvalidArgumentException('Solicitação duplicada ou sem aprovador.');
        }
        return $this->solicitacoes[$chave] = new SolicitacaoAprovacao(
            $id,
            $contratanteId,
            $tipo,
            $registroId,
            $versao,
            array_values(array_unique($aprovadores)),
        );
    }

    public function decidir(
        string $contratanteId,
        string $id,
        string $aprovadorId,
        int $versao,
        bool $aprovada,
        string $observacao,
    ): SolicitacaoAprovacao {
        $solicitacao = $this->solicitacoes[$this->chave($contratanteId, $id)]
            ?? throw new \InvalidArgumentException('Solicitação inexistente.');
        if ($solicitacao->contratanteId !== $contratanteId || !in_array($aprovadorId, $solicitacao->aprovadores, true)) {
            throw new AcessoNegado('Aprovação não autorizada.');
        }
        if ($solicitacao->versao !== $versao || $solicitacao->situacao !== 'pendente') {
            throw new \InvalidArgumentException('Versão divergente ou solicitação já decidida.');
        }
        $solicitacao->situacao = $aprovada ? 'aprovada' : 'rejeitada';
        $solicitacao->decididoPor = $aprovadorId;
        $solicitacao->observacao = $observacao;
        return $solicitacao;
    }

    private function chave(string $contratanteId, string $id): string
    {
        return $contratanteId . '|' . $id;
    }
}

