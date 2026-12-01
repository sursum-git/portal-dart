<?php

declare(strict_types=1);

require_once __DIR__ . '/apoio_persistencia_cliente.php';

function testarMigracaoCliente(Closure $teste): void
{
    $arquivo = dirname(__DIR__, 2) . '/migrations/009_criar_cliente.sql';
    verdadeiro(is_file($arquivo), 'A migração 009_criar_cliente.sql ainda não existe.');

    $host = getenv('BANCO_HOST') ?: '127.0.0.1';
    $porta = getenv('BANCO_PORTA') ?: '5432';
    $nome = getenv('BANCO_NOME') ?: 'portal';
    $usuario = getenv('BANCO_USUARIO') ?: 'portal';
    $senha = getenv('BANCO_SENHA') ?: '';
    $banco = new PDO("pgsql:host={$host};port={$porta};dbname={$nome}", $usuario, $senha, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    $banco->beginTransaction();
    try {
        $teste($banco);
    } finally {
        $banco->rollBack();
    }
}

function inserirRegistroMigracaoCliente(PDO $banco, string $tabela, array $dados): void
{
    $colunas = implode(', ', array_keys($dados));
    $parametros = implode(', ', array_fill(0, count($dados), '?'));
    $banco->prepare("INSERT INTO {$tabela} ({$colunas}) VALUES ({$parametros})")->execute(array_values($dados));
}

function uuidMigracaoCliente(PDO $banco): string
{
    return $banco->query('SELECT gen_random_uuid()')->fetchColumn();
}

function prepararContratanteMigracaoCliente(PDO $banco): array
{
    $contratante = uuidMigracaoCliente($banco);
    $unidade = uuidMigracaoCliente($banco);
    $situacao = uuidMigracaoCliente($banco);
    $cliente = uuidMigracaoCliente($banco);
    inserirRegistroMigracaoCliente($banco, 'contratante', ['id' => $contratante, 'nome' => 'Contratante teste']);
    $dados = ['contratante_id' => $contratante];
    inserirRegistroMigracaoCliente($banco, 'unidade_organizacional', $dados + ['id' => $unidade, 'nome' => 'Unidade teste']);
    inserirRegistroMigracaoCliente($banco, 'situacao_cliente', $dados + [
        'id' => $situacao, 'codigo' => 'ativo', 'nome' => 'Ativo', 'comportamento' => 'ativo',
    ]);
    inserirRegistroMigracaoCliente($banco, 'cliente', $dados + [
        'id' => $cliente, 'situacao_padrao_id' => $situacao, 'nome_abreviado' => 'Cliente', 'razao_social' => 'Cliente Ltda',
    ]);

    return [$contratante, $unidade, $situacao, $cliente];
}

function exigirRestricaoMigracaoCliente(PDO $banco, string $estado, Closure $alteracao): void
{
    $banco->exec('SAVEPOINT caso_cliente');
    try {
        $erro = lanca(PDOException::class, $alteracao);
        igual($estado, $erro->getCode(), $erro->getMessage());
    } finally {
        $banco->exec('ROLLBACK TO SAVEPOINT caso_cliente');
        $banco->exec('RELEASE SAVEPOINT caso_cliente');
    }
}

return static function (SuiteCore $suite): void {
    $suite->adicionar('Migração 009 cria tabelas e restringe todas as referências comerciais ao contratante', static function (): void {
        testarMigracaoCliente(static function (PDO $banco): void {
            $referencias = [
                'situacao_cliente' => [],
                'cliente' => ['situacao_cliente'],
                'cliente_unidade' => ['cliente', 'unidade_organizacional', 'situacao_cliente'],
                'tipo_documento' => [],
                'cliente_documento' => ['cliente', 'tipo_documento'],
                'pais' => [],
                'estado' => ['pais'],
                'cidade' => ['estado'],
                'bairro' => ['cidade'],
                'equivalencia_localidade_origem' => ['pais', 'estado', 'cidade', 'bairro'],
                'tipo_endereco' => [],
                'cliente_endereco' => ['cliente', 'pais', 'estado', 'cidade', 'bairro'],
                'cliente_endereco_tipo' => ['cliente_endereco', 'tipo_endereco'],
                'tipo_contato' => [],
                'aplicativo_comunicacao' => [],
                'cliente_contato' => ['cliente'],
                'cliente_contato_tipo' => ['cliente_contato', 'tipo_contato'],
                'cliente_contato_aplicativo' => ['cliente_contato', 'aplicativo_comunicacao'],
            ];
            $fks = $banco->query(<<<'SQL'
                SELECT fonte.relname AS fonte, destino.relname AS destino,
                       coluna_fonte.attnum = ANY(fk.conkey) AS tem_contratante,
                       array_position(fk.conkey, coluna_fonte.attnum) = array_position(fk.confkey, coluna_destino.attnum) AS mesmo_contratante
                FROM pg_constraint fk
                JOIN pg_class fonte ON fonte.oid = fk.conrelid
                JOIN pg_class destino ON destino.oid = fk.confrelid
                JOIN pg_namespace esquema ON esquema.oid = fonte.relnamespace
                LEFT JOIN pg_attribute coluna_fonte ON coluna_fonte.attrelid = fonte.oid AND coluna_fonte.attname = 'contratante_id'
                LEFT JOIN pg_attribute coluna_destino ON coluna_destino.attrelid = destino.oid AND coluna_destino.attname = 'contratante_id'
                WHERE fk.contype = 'f' AND esquema.nspname = current_schema()
                SQL)->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_ASSOC);
            foreach ($referencias as $tabela => $destinos) {
                $restricoes = $fks[$tabela] ?? [];
                $esperadas = ['contratante', ...$destinos];
                $encontradas = array_column($restricoes, 'destino');
                sort($esperadas);
                sort($encontradas);
                igual($esperadas, $encontradas, "Referências ausentes ou inesperadas na tabela {$tabela}");
                foreach ($restricoes as $fk) {
                    verdadeiro($fk['tem_contratante'] && ($fk['destino'] === 'contratante' || $fk['mesmo_contratante']),
                        "A referência {$tabela} → {$fk['destino']} deve utilizar o mesmo contratante.");
                }
            }

            $colunas = $banco->query(<<<'SQL'
                SELECT column_name, is_nullable FROM information_schema.columns
                WHERE table_schema = current_schema() AND table_name = 'auditoria_alteracao'
                SQL)->fetchAll(PDO::FETCH_KEY_PAIR);
            foreach (['origem', 'ip', 'sistema_operacional', 'equipamento'] as $coluna) {
                igual('YES', $colunas[$coluna] ?? null, "A auditoria deve aceitar {$coluna} opcional.");
            }
        });
    });

    $suite->adicionar('Migração 009 preserva o UUID de Cliente e impede unidade duplicada ou de outro contratante', static function (): void {
        testarMigracaoCliente(static function (PDO $banco): void {
            [$contratante, $unidade, $situacao, $cliente] = prepararContratanteMigracaoCliente($banco);
            [, $unidadeExterna, $situacaoExterna] = prepararContratanteMigracaoCliente($banco);
            igual('uuid', $banco->query("SELECT pg_typeof(id)::text FROM cliente WHERE id = '{$cliente}'")->fetchColumn());

            $vinculo = ['contratante_id' => $contratante, 'cliente_id' => $cliente];
            inserirRegistroMigracaoCliente($banco, 'cliente_unidade', $vinculo + ['unidade_id' => $unidade]);
            exigirRestricaoMigracaoCliente($banco, '23505', static fn () =>
                inserirRegistroMigracaoCliente($banco, 'cliente_unidade', $vinculo + ['unidade_id' => $unidade]));
            exigirRestricaoMigracaoCliente($banco, '23503', static fn () =>
                inserirRegistroMigracaoCliente($banco, 'cliente_unidade', $vinculo + ['unidade_id' => $unidadeExterna]));
            exigirRestricaoMigracaoCliente($banco, '23503', static fn () => $banco->exec(
                "UPDATE cliente_unidade SET situacao_excecao_id = '{$situacaoExterna}' WHERE cliente_id = '{$cliente}'",
            ));

            $idIncompleto = uuidMigracaoCliente($banco);
            inserirRegistroMigracaoCliente($banco, 'cliente', [
                'id' => $idIncompleto, 'contratante_id' => $contratante, 'situacao_padrao_id' => $situacao,
            ]);
            exigirRestricaoMigracaoCliente($banco, '23514', static fn () =>
                $banco->exec("UPDATE cliente SET id = gen_random_uuid() WHERE id = '{$idIncompleto}'"));
        });
    });

    $suite->adicionar('Migração 009 permite vigências adjacentes e rejeita documentos sobrepostos do mesmo tipo', static function (): void {
        testarMigracaoCliente(static function (PDO $banco): void {
            [$contratante, , , $cliente] = prepararContratanteMigracaoCliente($banco);
            $cnpj = uuidMigracaoCliente($banco);
            $inscricao = uuidMigracaoCliente($banco);
            $dados = ['contratante_id' => $contratante];
            inserirRegistroMigracaoCliente($banco, 'tipo_documento', $dados + ['id' => $cnpj, 'codigo' => 'cnpj', 'nome' => 'CNPJ']);
            inserirRegistroMigracaoCliente($banco, 'tipo_documento', $dados + ['id' => $inscricao, 'codigo' => 'ie', 'nome' => 'IE']);
            $dados += ['cliente_id' => $cliente, 'valor' => '123', 'origem' => 'teste'];

            inserirRegistroMigracaoCliente($banco, 'cliente_documento', $dados + [
                'tipo_documento_id' => $cnpj, 'inicio_em' => '2026-01-01T00:00:00Z', 'fim_em' => '2026-02-01T00:00:00Z',
            ]);
            inserirRegistroMigracaoCliente($banco, 'cliente_documento', $dados + [
                'tipo_documento_id' => $cnpj, 'inicio_em' => '2026-02-01T00:00:00Z',
            ]);
            inserirRegistroMigracaoCliente($banco, 'cliente_documento', $dados + [
                'tipo_documento_id' => $inscricao, 'inicio_em' => '2026-02-01T00:00:00Z',
            ]);

            exigirRestricaoMigracaoCliente($banco, '23P01', static fn () => inserirRegistroMigracaoCliente($banco, 'cliente_documento', $dados + [
                'tipo_documento_id' => $cnpj, 'inicio_em' => '2026-01-15T00:00:00Z', 'fim_em' => '2026-02-15T00:00:00Z',
            ]));
            exigirRestricaoMigracaoCliente($banco, '23P01', static fn () => inserirRegistroMigracaoCliente($banco, 'cliente_documento', $dados + [
                'tipo_documento_id' => $cnpj, 'inicio_em' => '2027-01-01T00:00:00Z',
            ]));
            exigirRestricaoMigracaoCliente($banco, '23514', static fn () => inserirRegistroMigracaoCliente($banco, 'cliente_documento', $dados + [
                'tipo_documento_id' => $cnpj, 'inicio_em' => '2025-01-01T00:00:00Z', 'fim_em' => '2025-01-01T00:00:00Z',
            ]));
        });
    });

    $suite->adicionar('Migração 009 valida coordenadas e permite apenas um endereço padrão por Cliente e tipo', static function (): void {
        testarMigracaoCliente(static function (PDO $banco): void {
            [$contratante, , $situacao, $cliente] = prepararContratanteMigracaoCliente($banco);
            $pais = uuidMigracaoCliente($banco);
            $tipo = uuidMigracaoCliente($banco);
            $outroTipo = uuidMigracaoCliente($banco);
            $endereco = uuidMigracaoCliente($banco);
            $outroEndereco = uuidMigracaoCliente($banco);
            $terceiroEndereco = uuidMigracaoCliente($banco);
            $outroCliente = uuidMigracaoCliente($banco);
            $dados = ['contratante_id' => $contratante];
            inserirRegistroMigracaoCliente($banco, 'pais', $dados + ['id' => $pais, 'nome' => 'Brasil', 'nome_normalizado' => 'brasil']);
            inserirRegistroMigracaoCliente($banco, 'tipo_endereco', $dados + ['id' => $tipo, 'codigo' => 'fiscal', 'nome' => 'Fiscal']);
            inserirRegistroMigracaoCliente($banco, 'tipo_endereco', $dados + ['id' => $outroTipo, 'codigo' => 'entrega', 'nome' => 'Entrega']);
            inserirRegistroMigracaoCliente($banco, 'cliente', $dados + ['id' => $outroCliente, 'situacao_padrao_id' => $situacao]);

            $baseEndereco = $dados + ['pais_id' => $pais, 'logradouro' => 'Rua Um', 'origem' => 'teste'];
            inserirRegistroMigracaoCliente($banco, 'cliente_endereco', $baseEndereco + [
                'cliente_id' => $cliente, 'id' => $endereco, 'latitude' => -90, 'longitude' => 180,
            ]);
            inserirRegistroMigracaoCliente($banco, 'cliente_endereco', $baseEndereco + [
                'cliente_id' => $cliente, 'id' => $outroEndereco, 'latitude' => 90, 'longitude' => -180,
            ]);
            inserirRegistroMigracaoCliente($banco, 'cliente_endereco', $baseEndereco + [
                'cliente_id' => $cliente, 'id' => $terceiroEndereco,
            ]);

            foreach ([['latitude' => 90.0000001], ['latitude' => -90.0000001], ['longitude' => 180.0000001], ['longitude' => -180.0000001]] as $coordenada) {
                exigirRestricaoMigracaoCliente($banco, '23514', static fn () =>
                    inserirRegistroMigracaoCliente($banco, 'cliente_endereco', $baseEndereco + ['cliente_id' => $cliente] + $coordenada));
            }

            $vinculo = $dados + ['cliente_id' => $cliente];
            inserirRegistroMigracaoCliente($banco, 'cliente_endereco_tipo', $vinculo + [
                'cliente_endereco_id' => $endereco, 'tipo_endereco_id' => $tipo, 'padrao' => 'true',
            ]);
            inserirRegistroMigracaoCliente($banco, 'cliente_endereco_tipo', $vinculo + [
                'cliente_endereco_id' => $endereco, 'tipo_endereco_id' => $outroTipo, 'padrao' => 'true',
            ]);
            exigirRestricaoMigracaoCliente($banco, '23P01', static fn () => inserirRegistroMigracaoCliente($banco, 'cliente_endereco_tipo', $vinculo + [
                'cliente_endereco_id' => $outroEndereco, 'tipo_endereco_id' => $tipo, 'padrao' => 'true',
            ]));
            foreach ([$outroEndereco, $terceiroEndereco] as $id) {
                inserirRegistroMigracaoCliente($banco, 'cliente_endereco_tipo', $vinculo + [
                    'cliente_endereco_id' => $id, 'tipo_endereco_id' => $tipo,
                ]);
            }
            exigirRestricaoMigracaoCliente($banco, '23503', static fn () => $banco->exec(
                "UPDATE cliente_endereco_tipo SET cliente_id = '{$outroCliente}' WHERE cliente_endereco_id = '{$endereco}'",
            ));

            $banco->exec("UPDATE tipo_endereco SET ativo = false WHERE id = '{$tipo}'");
            igual(3, $banco->query("SELECT count(*) FROM cliente_endereco_tipo WHERE tipo_endereco_id = '{$tipo}'")->fetchColumn());
            exigirRestricaoMigracaoCliente($banco, '23503', static fn () => $banco->exec("DELETE FROM tipo_endereco WHERE id = '{$tipo}'"));
        });
    });

    $suite->adicionar('Migração 009 permite várias finalidades e apenas um contato principal por Cliente e finalidade', static function (): void {
        testarMigracaoCliente(static function (PDO $banco): void {
            [$contratante, , $situacao, $cliente] = prepararContratanteMigracaoCliente($banco);
            $tipo = uuidMigracaoCliente($banco);
            $outroTipo = uuidMigracaoCliente($banco);
            $contato = uuidMigracaoCliente($banco);
            $outroContato = uuidMigracaoCliente($banco);
            $terceiroContato = uuidMigracaoCliente($banco);
            $outroCliente = uuidMigracaoCliente($banco);
            $dados = ['contratante_id' => $contratante];
            inserirRegistroMigracaoCliente($banco, 'tipo_contato', $dados + ['id' => $tipo, 'codigo' => 'fiscal', 'nome' => 'Fiscal']);
            inserirRegistroMigracaoCliente($banco, 'tipo_contato', $dados + ['id' => $outroTipo, 'codigo' => 'comercial', 'nome' => 'Comercial']);
            inserirRegistroMigracaoCliente($banco, 'cliente', $dados + ['id' => $outroCliente, 'situacao_padrao_id' => $situacao]);

            $baseContato = $dados + ['cliente_id' => $cliente, 'meio' => 'email', 'origem' => 'teste'];
            inserirRegistroMigracaoCliente($banco, 'cliente_contato', $baseContato + ['id' => $contato, 'valor' => 'um@example.com']);
            inserirRegistroMigracaoCliente($banco, 'cliente_contato', $baseContato + ['id' => $outroContato, 'valor' => 'dois@example.com']);
            inserirRegistroMigracaoCliente($banco, 'cliente_contato', $baseContato + ['id' => $terceiroContato, 'valor' => 'tres@example.com']);
            $vinculo = $dados + ['cliente_id' => $cliente];
            foreach ([$tipo, $outroTipo] as $finalidade) {
                inserirRegistroMigracaoCliente($banco, 'cliente_contato_tipo', $vinculo + [
                    'cliente_contato_id' => $contato, 'tipo_contato_id' => $finalidade, 'principal' => 'true',
                ]);
            }
            exigirRestricaoMigracaoCliente($banco, '23P01', static fn () => inserirRegistroMigracaoCliente($banco, 'cliente_contato_tipo', $vinculo + [
                'cliente_contato_id' => $outroContato, 'tipo_contato_id' => $tipo, 'principal' => 'true',
            ]));
            foreach ([$outroContato, $terceiroContato] as $id) {
                inserirRegistroMigracaoCliente($banco, 'cliente_contato_tipo', $vinculo + [
                    'cliente_contato_id' => $id, 'tipo_contato_id' => $tipo,
                ]);
            }
            exigirRestricaoMigracaoCliente($banco, '23503', static fn () => $banco->exec(
                "UPDATE cliente_contato_tipo SET cliente_id = '{$outroCliente}' WHERE cliente_contato_id = '{$contato}'",
            ));
        });
    });

    $suite->adicionar('Atualização de 009 até 013 conserva vínculos e períodos já gravados e aceita reaplicação', static function (): void {
        $banco = conectarBancoPersistenciaCliente();
        $esquema = 'mig_cliente_' . str_replace('-', '', uuidPersistenciaCliente($banco));
        $banco->exec("CREATE SCHEMA {$esquema}");
        try {
            $banco->exec("SET search_path TO {$esquema}, public");
            $migracoes = glob(dirname(__DIR__, 2) . '/migrations/*.sql');
            sort($migracoes);
            $aplicar = static function (int $numero) use ($banco, $migracoes): void {
                $prefixo = sprintf('%03d_', $numero);
                $arquivo = array_values(array_filter($migracoes, fn ($p) => str_starts_with(basename($p), $prefixo)));
                igual(1, count($arquivo), "A migração {$numero} deve existir.");
                $banco->exec(file_get_contents($arquivo[0]));
            };
            foreach (range(1, 9) as $numero) {
                $aplicar($numero);
            }
            $ids = prepararPersistenciaCliente($banco);
            [$contratante, $cliente] = [$ids['contratante'], uuidPersistenciaCliente($banco)];
            inserirPersistenciaCliente($banco, 'cliente', ['id' => $cliente, 'contratante_id' => $contratante, 'situacao_padrao_id' => $ids['situacao_ativa']]);
            $tipoEndereco = uuidPersistenciaCliente($banco);
            inserirPersistenciaCliente($banco, 'tipo_endereco', ['id' => $tipoEndereco, 'contratante_id' => $contratante, 'codigo' => 'entrega', 'nome' => 'Entrega']);
            $base = ['contratante_id' => $contratante, 'cliente_id' => $cliente];
            foreach (['endereco', 'contato'] as $especie) {
                foreach ([true, false] as $preferido) {
                    $id = uuidPersistenciaCliente($banco);
                    $campos = $especie === 'endereco' ? ['pais_id' => $ids['pais'], 'logradouro' => 'Rua'] : ['meio' => 'email', 'valor' => 'a@b.test'];
                    inserirPersistenciaCliente($banco, "cliente_{$especie}", $base + $campos + [
                        'id' => $id, 'inicio_em' => '2026-01-01T00:00:00Z', 'origem' => 'legado',
                    ]);
                    $marca = $especie === 'endereco' ? 'padrao' : 'principal';
                    inserirPersistenciaCliente($banco, "cliente_{$especie}_tipo", $base + ["cliente_{$especie}_id" => $id,
                        "tipo_{$especie}_id" => $especie === 'endereco' ? $tipoEndereco : $ids['tipo_contato'],
                        $marca => $preferido ? 'true' : 'false']);
                }
            }
            $aplicar(10);
            $aplicar(11);
            $aplicar(11);
            foreach (['endereco', 'contato'] as $especie) {
                igual(2, $banco->query("SELECT count(*) FROM cliente_{$especie}_tipo WHERE lower(vigencia) = '2026-01-01T00:00:00Z'")->fetchColumn());
            }
            $aplicar(12);
            foreach (range(9, 12) as $numero) {
                $aplicar($numero);
            }
            foreach (['endereco', 'contato'] as $especie) {
                $marca = $especie === 'endereco' ? 'padrao' : 'principal';
                $resumo = $banco->query("SELECT count(*) AS total,
                    count(*) FILTER (WHERE {$marca} AND periodos_preferencia = tstzmultirange(vigencia)) AS preferidos,
                    count(*) FILTER (WHERE NOT {$marca} AND isempty(periodos_preferencia)) AS secundarios
                    FROM cliente_{$especie}_tipo")->fetch(PDO::FETCH_ASSOC);
                igual(['total' => 2, 'preferidos' => 1, 'secundarios' => 1], $resumo);
            }
            // Gravar preferências parciais ainda na 012 antes de atualizar o banco.
            $historico = static function () use ($banco): array {
                $linhas = [];
                foreach (['endereco', 'contato'] as $especie) {
                    $linhas[$especie] = $banco->query("SELECT cliente_{$especie}_id, periodos_preferencia::text
                        FROM cliente_{$especie}_tipo ORDER BY cliente_{$especie}_id")->fetchAll(PDO::FETCH_ASSOC);
                }
                return $linhas;
            };
            foreach (['endereco' => 'padrao', 'contato' => 'principal'] as $especie => $marca) {
                $banco->exec("UPDATE cliente_{$especie}_tipo SET periodos_preferencia = '{[2026-01-01T00:00:00Z,2026-03-01T00:00:00Z)}' WHERE {$marca}");
                $banco->exec("UPDATE cliente_{$especie}_tipo SET periodos_preferencia = '{[2026-03-01T00:00:00Z,)}' WHERE NOT {$marca}");
            }
            $antes = $historico();
            $aplicar(13);
            foreach (range(9, 13) as $numero) {
                $aplicar($numero);
            }
            igual($antes, $historico(), 'Aplicar e reaplicar a migração 013 deve conservar cada período.');
        } finally {
            if ($banco->inTransaction()) {
                $banco->rollBack();
            }
            $banco->exec('RESET search_path');
            $banco->exec("DROP SCHEMA {$esquema} CASCADE");
        }
    });
};
