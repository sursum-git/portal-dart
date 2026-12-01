<?php

declare(strict_types=1);

namespace Portal\Core\InteligenciaArtificial;

use Portal\Core\Seguranca\AcessoNegado;
use Portal\Core\Seguranca\Autorizador;
use Portal\Core\Seguranca\ContextoAcesso;

final class AssistenteConsulta
{
    /** @var list<array{usuarioId: string, contratanteId: string, ferramenta: string, correlacao: string, situacao: string}> */
    private array $chamadas = [];
    /** @var array<string, list<RespostaAssistente>> */
    private array $conversas = [];

    public function __construct(
        private readonly CatalogoFerramentasIa $catalogo,
        private readonly Autorizador $autorizador,
    ) {
    }

    /** @param array<string, mixed> $argumentos */
    public function consultar(
        ContextoAcesso $contexto,
        string $conversaId,
        string $codigoFerramenta,
        array $argumentos,
        string $contratanteAlvo,
        string $unidadeAlvo,
        string $correlacao,
    ): RespostaAssistente {
        if ($this->contemInstrucaoLivre($argumentos)) {
            $this->auditar($contexto, $codigoFerramenta, $correlacao, 'rejeitado');
            throw new \InvalidArgumentException('SQL, código e comandos livres não são permitidos.');
        }

        $ferramenta = $this->catalogo->obter($codigoFerramenta);

        try {
            $this->autorizador->exigir(
                $contexto,
                $ferramenta->recurso,
                $ferramenta->operacao,
                $contratanteAlvo,
                $unidadeAlvo,
            );
        } catch (AcessoNegado $erro) {
            $this->auditar($contexto, $codigoFerramenta, $correlacao, 'negado');
            throw $erro;
        }

        $resultado = $ferramenta->executar($argumentos);
        if (!is_string($resultado['conteudo'] ?? null) || !is_array($resultado['fontes'] ?? null)) {
            $this->auditar($contexto, $codigoFerramenta, $correlacao, 'falhou');
            throw new \UnexpectedValueException('Ferramenta retornou resposta sem conteúdo ou fontes.');
        }

        $fontes = [];
        foreach ($resultado['fontes'] as $fonte) {
            if (!is_array($fonte) || !is_string($fonte['tipo'] ?? null) || !is_string($fonte['referencia'] ?? null)) {
                throw new \UnexpectedValueException('Fonte de resposta inválida.');
            }
            $fontes[] = ['tipo' => $fonte['tipo'], 'referencia' => $fonte['referencia']];
        }

        $resposta = new RespostaAssistente(
            $resultado['conteudo'],
            $fontes,
            $codigoFerramenta,
            $correlacao,
        );
        $this->conversas[$this->chaveConversa($contexto, $conversaId)][] = $resposta;
        $this->auditar($contexto, $codigoFerramenta, $correlacao, 'sucesso');

        return $resposta;
    }

    /** @return list<array{usuarioId: string, contratanteId: string, ferramenta: string, correlacao: string, situacao: string}> */
    public function auditoria(): array
    {
        return $this->chamadas;
    }

    /** @return list<RespostaAssistente> */
    public function historico(ContextoAcesso $contexto, string $conversaId): array
    {
        return $this->conversas[$this->chaveConversa($contexto, $conversaId)] ?? [];
    }

    /** @param array<string, mixed> $argumentos */
    private function contemInstrucaoLivre(array $argumentos): bool
    {
        foreach ($argumentos as $chave => $valor) {
            if (in_array(strtolower((string) $chave), ['sql', 'script', 'comando'], true)) {
                return true;
            }
            if (is_array($valor) && $this->contemInstrucaoLivre($valor)) {
                return true;
            }
        }
        return false;
    }

    private function auditar(ContextoAcesso $contexto, string $ferramenta, string $correlacao, string $situacao): void
    {
        $this->chamadas[] = [
            'usuarioId' => $contexto->usuarioId,
            'contratanteId' => $contexto->contratanteId,
            'ferramenta' => $ferramenta,
            'correlacao' => $correlacao,
            'situacao' => $situacao,
        ];
    }

    private function chaveConversa(ContextoAcesso $contexto, string $conversaId): string
    {
        return $contexto->contratanteId . '|' . $contexto->usuarioId . '|' . $conversaId;
    }
}

