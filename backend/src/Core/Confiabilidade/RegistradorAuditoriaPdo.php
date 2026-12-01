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
