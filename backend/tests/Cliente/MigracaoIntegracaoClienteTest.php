<?php

declare(strict_types=1);

require_once __DIR__ . '/apoio_persistencia_cliente.php';

function testarMigracaoIntegracaoCliente(Closure $teste): void
{
    $arquivo = dirname(__DIR__, 2) . '/migrations/010_criar_integracao_cliente.sql';
    verdadeiro(is_file($arquivo), 'A migração 010_criar_integracao_cliente.sql ainda não existe.');

    $banco = conectarBancoPersistenciaCliente();
    $banco->beginTransaction();
    try {
        $teste($banco);
    } finally {
        if ($banco->inTransaction()) {
            $banco->rollBack();
        }
    }
}

function exigirRestricaoIntegracaoCliente(PDO $banco, string $estado, Closure $alteracao): void
{
    $banco->exec('SAVEPOINT caso_integracao_cliente');
    try {
        $erro = lanca(PDOException::class, $alteracao);
        igual($estado, $erro->getCode(), $erro->getMessage());
    } finally {
        $banco->exec('ROLLBACK TO SAVEPOINT caso_integracao_cliente');
        $banco->exec('RELEASE SAVEPOINT caso_integracao_cliente');
    }
}

return static function (SuiteCore $suite): void {
    $suite->adicionar('Migração 010 cria estruturas da integração e mantém FKs no mesmo contratante', static function (): void {
        testarMigracaoIntegracaoCliente(static function (PDO $banco): void {
            $tabelas = [
                'identificador_integracao_cliente',
                'mensagem_integracao_cliente',
                'versao_campo_cliente',
                'conflito_sincronizacao_cliente',
                'tentativa_integracao_cliente',
                'configuracao_integracao_cliente',
            ];
            $encontradas = $banco->query(
                "SELECT table_name FROM information_schema.tables
                  WHERE table_schema = current_schema()
                    AND table_name LIKE '%integracao_cliente'
                     OR table_schema = current_schema()
                    AND table_name IN ('versao_campo_cliente', 'conflito_sincronizacao_cliente')
                  ORDER BY table_name",
            )->fetchAll(PDO::FETCH_COLUMN);
            foreach ($tabelas as $tabela) {
                verdadeiro(in_array($tabela, $encontradas, true), "Tabela ausente: {$tabela}");
            }

            $fks = $banco->query(<<<'SQL'
                SELECT fonte.relname AS fonte, destino.relname AS destino,
                       coluna_fonte.attnum = ANY(fk.conkey) AS tem_contratante,
                       array_position(fk.conkey, coluna_fonte.attnum) =
                           array_position(fk.confkey, coluna_destino.attnum) AS mesmo_contratante
                  FROM pg_constraint fk
                  JOIN pg_class fonte ON fonte.oid = fk.conrelid
                  JOIN pg_class destino ON destino.oid = fk.confrelid
                  JOIN pg_namespace esquema ON esquema.oid = fonte.relnamespace
                  LEFT JOIN pg_attribute coluna_fonte
                    ON coluna_fonte.attrelid = fonte.oid AND coluna_fonte.attname = 'contratante_id'
                  LEFT JOIN pg_attribute coluna_destino
                    ON coluna_destino.attrelid = destino.oid AND coluna_destino.attname = 'contratante_id'
                 WHERE fk.contype = 'f'
                   AND esquema.nspname = current_schema()
                   AND fonte.relname IN (
                       'identificador_integracao_cliente',
                       'mensagem_integracao_cliente',
                       'versao_campo_cliente',
                       'conflito_sincronizacao_cliente',
                       'tentativa_integracao_cliente',
                       'configuracao_integracao_cliente'
                   )
                SQL)->fetchAll(PDO::FETCH_ASSOC);
            verdadeiro(count($fks) >= 12, 'As estruturas de integração não possuem todas as referências esperadas.');
            foreach ($fks as $fk) {
                verdadeiro(
                    $fk['tem_contratante']
                    && ($fk['destino'] === 'contratante' || $fk['mesmo_contratante']),
                    "A referência {$fk['fonte']} → {$fk['destino']} deve usar o mesmo contratante.",
                );
            }

            $indices = implode("\n", $banco->query(<<<'SQL'
                SELECT indexdef FROM pg_indexes
                 WHERE schemaname = current_schema()
                   AND tablename IN ('identificador_integracao_cliente', 'mensagem_integracao_cliente')
                SQL)->fetchAll(PDO::FETCH_COLUMN));
            verdadeiro(
                str_contains($indices, '(contratante_id, sistema, unidade_id, codigo_externo)'),
                'Falta unicidade do identificador externo por sistema e unidade.',
            );
            verdadeiro(
                str_contains($indices, '(contratante_id, sistema, chave_idempotencia)'),
                'Falta unicidade da chave idempotente por sistema e contratante.',
            );
        });
    });

    $suite->adicionar('Migração 010 rejeita duplicidade, estados e modos inválidos', static function (): void {
        testarMigracaoIntegracaoCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco, 'Integração B1');
            $base = [
                'contratante_id' => $ids['contratante'],
                'cliente_id' => uuidPersistenciaCliente($banco),
            ];
            inserirPersistenciaCliente($banco, 'cliente', [
                'id' => $base['cliente_id'],
                'contratante_id' => $ids['contratante'],
                'situacao_padrao_id' => $ids['situacao_ativa'],
                'nome_abreviado' => 'Integração',
                'razao_social' => 'Integração Ltda',
            ]);

            $identificador = $base + [
                'id' => uuidPersistenciaCliente($banco),
                'sistema' => 'erp-principal',
                'unidade_id' => $ids['unidade'],
                'codigo_externo' => 'CLI-100',
            ];
            inserirPersistenciaCliente($banco, 'identificador_integracao_cliente', $identificador);
            exigirRestricaoIntegracaoCliente($banco, '23505', static fn () =>
                inserirPersistenciaCliente($banco, 'identificador_integracao_cliente', $identificador + [
                    'id' => uuidPersistenciaCliente($banco),
                ]));

            $mensagem = [
                'id' => uuidPersistenciaCliente($banco),
                'contratante_id' => $ids['contratante'],
                'sistema' => 'erp-principal',
                'unidade_id' => $ids['unidade'],
                'chave_idempotencia' => 'mensagem-100',
                'hash_carga' => str_repeat('a', 64),
                'carga' => '{}',
                'resultado' => '{}',
                'situacao' => 'aplicado',
                'correlacao' => uuidPersistenciaCliente($banco),
            ];
            inserirPersistenciaCliente($banco, 'mensagem_integracao_cliente', $mensagem);
            exigirRestricaoIntegracaoCliente($banco, '23505', static fn () =>
                inserirPersistenciaCliente($banco, 'mensagem_integracao_cliente', $mensagem + [
                    'id' => uuidPersistenciaCliente($banco),
                    'hash_carga' => str_repeat('b', 64),
                ]));

            $conflito = $base + [
                'id' => uuidPersistenciaCliente($banco),
                'unidade_id' => $ids['unidade'],
                'campo' => 'razao_social',
                'valor_base' => 'null',
                'valor_portal' => '"Portal"',
                'valor_erp' => '"ERP"',
                'situacao' => 'estado-invalido',
                'correlacao' => uuidPersistenciaCliente($banco),
            ];
            exigirRestricaoIntegracaoCliente($banco, '23514', static fn () =>
                inserirPersistenciaCliente($banco, 'conflito_sincronizacao_cliente', $conflito));

            foreach (['observacao', 'envio'] as $modo) {
                inserirPersistenciaCliente($banco, 'configuracao_integracao_cliente', [
                    'contratante_id' => $ids['contratante'],
                    'sistema' => "erp-{$modo}",
                    'unidade_id' => $ids['unidade'],
                    'modo' => $modo,
                ]);
            }
            exigirRestricaoIntegracaoCliente($banco, '23514', static fn () =>
                inserirPersistenciaCliente($banco, 'configuracao_integracao_cliente', [
                    'contratante_id' => $ids['contratante'],
                    'sistema' => 'erp-invalido',
                    'unidade_id' => $ids['unidade'],
                    'modo' => 'direto',
                ]));
        });
    });
};
