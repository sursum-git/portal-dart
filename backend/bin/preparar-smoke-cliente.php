<?php

declare(strict_types=1);

use Portal\Core\Seguranca\ServicoTokenJwt;

require_once dirname(__DIR__) . '/bootstrap.php';

$ambiente = strtolower((string) (getenv('AMBIENTE') ?: ''));
if (!in_array($ambiente, ['local', 'teste', 'testing', 'desenvolvimento', 'development'], true)) {
    fwrite(STDERR, "O preparo do smoke de Cliente só pode rodar em ambiente local ou de teste.\n");
    exit(2);
}

$pdo = new PDO(
    sprintf(
        'pgsql:host=%s;port=%s;dbname=%s',
        getenv('BANCO_HOST') ?: '127.0.0.1',
        getenv('BANCO_PORTA') ?: '5432',
        getenv('BANCO_NOME') ?: 'portal',
    ),
    getenv('BANCO_USUARIO') ?: 'portal',
    getenv('BANCO_SENHA') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);

$ids = [
    'contratanteId' => '8fba0000-0000-4000-8000-000000000001',
    'unidadeId' => '8fba0000-0000-4000-8000-000000000002',
    'usuarioId' => '8fba0000-0000-4000-8000-000000000003',
    'grupoId' => '8fba0000-0000-4000-8000-000000000004',
    'situacaoId' => '8fba0000-0000-4000-8000-000000000005',
    'clienteId' => '8fba0000-0000-4000-8000-000000000006',
];

$executar = static function (PDO $pdo, string $sql, array $parametros = []): void {
    $comando = $pdo->prepare($sql);
    $comando->execute($parametros);
};

$pdo->beginTransaction();
try {
    $executar(
        $pdo,
        'INSERT INTO contratante (id, nome, ativo)
         VALUES (:id, :nome, TRUE)
         ON CONFLICT (id) DO UPDATE SET nome = EXCLUDED.nome, ativo = TRUE',
        ['id' => $ids['contratanteId'], 'nome' => 'Contratante Smoke Cliente'],
    );
    $executar(
        $pdo,
        'INSERT INTO unidade_organizacional (id, contratante_id, nome, ativo)
         VALUES (:id, :contratante, :nome, TRUE)
         ON CONFLICT (id) DO UPDATE SET nome = EXCLUDED.nome, ativo = TRUE',
        [
            'id' => $ids['unidadeId'],
            'contratante' => $ids['contratanteId'],
            'nome' => 'Unidade Smoke Cliente',
        ],
    );
    $executar(
        $pdo,
        'INSERT INTO usuario (id, contratante_id, nome, identificador_login, ativo)
         VALUES (:id, :contratante, :nome, :login, TRUE)
         ON CONFLICT (id) DO UPDATE SET nome = EXCLUDED.nome, ativo = TRUE',
        [
            'id' => $ids['usuarioId'],
            'contratante' => $ids['contratanteId'],
            'nome' => 'Usuário Smoke Cliente',
            'login' => 'smoke-cliente-bloco-a',
        ],
    );
    $executar(
        $pdo,
        'INSERT INTO grupo_acesso (id, contratante_id, nome)
         VALUES (:id, :contratante, :nome)
         ON CONFLICT (id) DO UPDATE SET nome = EXCLUDED.nome',
        [
            'id' => $ids['grupoId'],
            'contratante' => $ids['contratanteId'],
            'nome' => 'Smoke Cliente Bloco A',
        ],
    );
    $executar(
        $pdo,
        'INSERT INTO usuario_grupo (contratante_id, usuario_id, grupo_id)
         VALUES (:contratante, :usuario, :grupo)
         ON CONFLICT DO NOTHING',
        [
            'contratante' => $ids['contratanteId'],
            'usuario' => $ids['usuarioId'],
            'grupo' => $ids['grupoId'],
        ],
    );
    $executar(
        $pdo,
        'INSERT INTO usuario_unidade (contratante_id, usuario_id, unidade_id)
         VALUES (:contratante, :usuario, :unidade)
         ON CONFLICT DO NOTHING',
        [
            'contratante' => $ids['contratanteId'],
            'usuario' => $ids['usuarioId'],
            'unidade' => $ids['unidadeId'],
        ],
    );

    foreach (['consultar' => '0007', 'criar' => '0008', 'alterar' => '0009'] as $operacao => $sufixo) {
        $executar(
            $pdo,
            'INSERT INTO permissao_grupo
                (id, contratante_id, grupo_id, recurso, operacao, unidade_id)
             VALUES (:id, :contratante, :grupo, :recurso, :operacao, :unidade)
             ON CONFLICT (contratante_id, grupo_id, recurso, operacao, unidade_id)
             DO UPDATE SET id = EXCLUDED.id',
            [
                'id' => '8fba0000-0000-4000-8000-00000000' . $sufixo,
                'contratante' => $ids['contratanteId'],
                'grupo' => $ids['grupoId'],
                'recurso' => 'cliente',
                'operacao' => $operacao,
                'unidade' => $ids['unidadeId'],
            ],
        );
    }

    $executar(
        $pdo,
        'INSERT INTO situacao_cliente (id, contratante_id, codigo, nome, comportamento, ativo)
         VALUES (:id, :contratante, :codigo, :nome, :comportamento, TRUE)
         ON CONFLICT (id) DO UPDATE
         SET nome = EXCLUDED.nome, comportamento = EXCLUDED.comportamento, ativo = TRUE',
        [
            'id' => $ids['situacaoId'],
            'contratante' => $ids['contratanteId'],
            'codigo' => 'ativo',
            'nome' => 'Ativo',
            'comportamento' => 'ativo',
        ],
    );

    $executar(
        $pdo,
        "DELETE FROM auditoria_alteracao
          WHERE contratante_id = :contratante AND tipo = 'cliente' AND registro_id = :cliente",
        ['contratante' => $ids['contratanteId'], 'cliente' => $ids['clienteId']],
    );
    $executar(
        $pdo,
        'DELETE FROM cliente_contato WHERE contratante_id = :contratante AND cliente_id = :cliente',
        ['contratante' => $ids['contratanteId'], 'cliente' => $ids['clienteId']],
    );
    $executar(
        $pdo,
        'DELETE FROM cliente_unidade
          WHERE contratante_id = :contratante AND cliente_id = :cliente',
        ['contratante' => $ids['contratanteId'], 'cliente' => $ids['clienteId']],
    );
    $executar(
        $pdo,
        'DELETE FROM cliente
          WHERE contratante_id = :contratante AND id = :cliente',
        ['contratante' => $ids['contratanteId'], 'cliente' => $ids['clienteId']],
    );

    $pdo->commit();
} catch (Throwable $erro) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $erro;
}

$tokens = ServicoTokenJwt::doAmbiente();
$ids['token'] = $tokens->emitir($ids['usuarioId'], $ids['contratanteId'], 900);

echo json_encode($ids, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . PHP_EOL;
