<?php

declare(strict_types=1);

namespace Portal\Core\Confiabilidade;

use JsonException;
use PDO;
use Portal\Core\Seguranca\ContextoAcesso;

final readonly class RegistradorAuditoriaPdo
{
    public function __construct(private PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function usaConexao(PDO $pdo): bool
    {
        return $this->pdo === $pdo;
    }

    public function ultimaVersao(string $contratanteId, string $tipo, string $registroId): int
    {
        $consulta = $this->pdo->prepare(
            'SELECT max(versao_nova) FROM auditoria_alteracao WHERE contratante_id = ? AND tipo = ? AND registro_id = ?',
        );
        $consulta->execute([$contratanteId, $tipo, $registroId]);

        return (int) $consulta->fetchColumn();
    }

    /** @return list<array<string, mixed>> */
    public function historico(string $contratanteId, string $tipo, string $registroId,
        ?int $limite = null, int $deslocamento = 0): array
    {
        $consulta = $this->pdo->prepare(
            'SELECT versao_anterior, versao_nova, antes, depois, usuario_id, programa, correlacao,
                    origem, ip, sistema_operacional, equipamento, ocorrido_em
               FROM auditoria_alteracao
              WHERE contratante_id = ? AND tipo = ? AND registro_id = ?
              ORDER BY versao_nova, ocorrido_em, id LIMIT ? OFFSET ?',
        );
        $consulta->execute([$contratanteId, $tipo, $registroId, $limite, $deslocamento]);
        $linhas = $consulta->fetchAll(PDO::FETCH_ASSOC);
        foreach ($linhas as &$linha) {
            $linha['antes'] = json_decode($linha['antes'], true, flags: JSON_THROW_ON_ERROR);
            $linha['depois'] = json_decode($linha['depois'], true, flags: JSON_THROW_ON_ERROR);
        }

        return $linhas;
    }

    /**
     * @param array<string, mixed> $antes
     * @param array<string, mixed> $depois
     * @throws JsonException
     */
    public function registrar(
        ContextoAcesso $contexto,
        string $tipo,
        string $registroId,
        int $versaoAnterior,
        int $versaoNova,
        array $antes,
        array $depois,
        MetadadosOperacao $metadados,
    ): void {
        $comando = $this->pdo->prepare(
            'INSERT INTO auditoria_alteracao (
                id, contratante_id, tipo, registro_id, versao_anterior, versao_nova,
                antes, depois, usuario_id, programa, correlacao, origem, ip, sistema_operacional, equipamento
             ) VALUES (
                gen_random_uuid(), :contratante, :tipo, :registro, :versao_anterior, :versao_nova,
                CAST(:antes AS jsonb), CAST(:depois AS jsonb), :usuario, :programa, :correlacao,
                :origem, CAST(:ip AS inet), :sistema_operacional, :equipamento
             )',
        );
        $comando->execute([
            'contratante' => $contexto->contratanteId,
            'tipo' => $tipo,
            'registro' => $registroId,
            'versao_anterior' => $versaoAnterior,
            'versao_nova' => $versaoNova,
            'antes' => json_encode($antes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'depois' => json_encode($depois, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'usuario' => $contexto->usuarioId,
            'programa' => $metadados->programa,
            'correlacao' => $metadados->correlacao,
            'origem' => $metadados->origem,
            'ip' => $metadados->ip,
            'sistema_operacional' => $metadados->sistemaOperacional,
            'equipamento' => $metadados->equipamento,
        ]);
    }
}
