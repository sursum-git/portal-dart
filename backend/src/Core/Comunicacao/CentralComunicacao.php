<?php

declare(strict_types=1);

namespace Portal\Core\Comunicacao;

use Portal\Core\Seguranca\AcessoNegado;
use Portal\Core\Seguranca\ContextoAcesso;

final class CentralComunicacao
{
    /** @var array<string, array{contratante: string, setores: list<string>, usuarios: list<string>, mensagens: list<MensagemInterna>}> */
    private array $conversas = [];
    /** @var array<string, Comunicado> */
    private array $comunicados = [];
    /** @var array<string, true> */
    private array $leituras = [];

    /** @param list<string> $setores @param list<string> $usuarios */
    public function criarConversa(ContextoAcesso $autor, string $id, array $setores, array $usuarios): void
    {
        if (isset($this->conversas[$id]) || ($setores === [] && $usuarios === [])) {
            throw new \InvalidArgumentException('Conversa duplicada ou sem participantes.');
        }
        $this->conversas[$id] = [
            'contratante' => $autor->contratanteId,
            'setores' => array_values(array_unique($setores)),
            'usuarios' => array_values(array_unique([...$usuarios, $autor->usuarioId])),
            'mensagens' => [],
        ];
    }

    /** @param list<string> $setoresDoUsuario */
    public function enviar(
        ContextoAcesso $autor,
        array $setoresDoUsuario,
        string $conversaId,
        string $texto,
    ): MensagemInterna {
        $conversa = &$this->conversas[$conversaId];
        if (!isset($conversa)
            || $conversa['contratante'] !== $autor->contratanteId
            || (!$this->intersecta($conversa['setores'], $setoresDoUsuario)
                && !in_array($autor->usuarioId, $conversa['usuarios'], true))) {
            throw new AcessoNegado('Conversa não autorizada.');
        }
        if (trim($texto) === '') {
            throw new \InvalidArgumentException('Mensagem vazia.');
        }
        $mensagem = new MensagemInterna(bin2hex(random_bytes(16)), $conversaId, $autor->usuarioId, $texto);
        $conversa['mensagens'][] = $mensagem;
        return $mensagem;
    }

    /** @param list<string> $setores */
    public function publicarComunicado(
        ContextoAcesso $autor,
        string $id,
        string $titulo,
        array $setores,
        \DateTimeImmutable $vigenciaInicial,
        \DateTimeImmutable $vigenciaFinal,
    ): Comunicado {
        if (isset($this->comunicados[$id]) || $vigenciaFinal < $vigenciaInicial || $setores === []) {
            throw new \InvalidArgumentException('Comunicado inválido.');
        }
        return $this->comunicados[$id] = new Comunicado(
            $id,
            $autor->contratanteId,
            $titulo,
            array_values(array_unique($setores)),
            $vigenciaInicial,
            $vigenciaFinal,
        );
    }

    /** @param list<string> $setoresDoUsuario @return list<Comunicado> */
    public function comunicadosPara(ContextoAcesso $contexto, array $setoresDoUsuario, \DateTimeImmutable $momento): array
    {
        return array_values(array_filter(
            $this->comunicados,
            fn (Comunicado $comunicado): bool => $comunicado->contratanteId === $contexto->contratanteId
                && $momento >= $comunicado->vigenciaInicial
                && $momento <= $comunicado->vigenciaFinal
                && $this->intersecta($comunicado->setores, $setoresDoUsuario),
        ));
    }

    /** @param list<string> $setoresDoUsuario */
    public function marcarComunicadoLido(
        ContextoAcesso $contexto,
        array $setoresDoUsuario,
        string $comunicadoId,
    ): void
    {
        $comunicado = $this->comunicados[$comunicadoId] ?? throw new \InvalidArgumentException('Comunicado inexistente.');
        if ($comunicado->contratanteId !== $contexto->contratanteId
            || !$this->intersecta($comunicado->setores, $setoresDoUsuario)) {
            throw new AcessoNegado('Comunicado não autorizado.');
        }
        $this->leituras[$this->chaveLeitura($contexto->contratanteId, $comunicadoId, $contexto->usuarioId)] = true;
    }

    public function foiLido(string $contratanteId, string $comunicadoId, string $usuarioId): bool
    {
        return isset($this->leituras[$this->chaveLeitura($contratanteId, $comunicadoId, $usuarioId)]);
    }

    /** @param list<string> $a @param list<string> $b */
    private function intersecta(array $a, array $b): bool
    {
        return array_intersect($a, $b) !== [];
    }

    private function chaveLeitura(string $contratanteId, string $comunicadoId, string $usuarioId): string
    {
        return $contratanteId . '|' . $comunicadoId . '|' . $usuarioId;
    }
}

