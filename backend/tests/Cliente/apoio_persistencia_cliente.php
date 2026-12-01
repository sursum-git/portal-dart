<?php

declare(strict_types=1);

function conectarBancoPersistenciaCliente(): PDO
{
    $host = getenv('BANCO_HOST') ?: '127.0.0.1';
    $porta = getenv('BANCO_PORTA') ?: '5432';
    $nome = getenv('BANCO_NOME') ?: 'portal';
    $usuario = getenv('BANCO_USUARIO') ?: 'portal';
    $senha = getenv('BANCO_SENHA') ?: '';

    return new PDO("pgsql:host={$host};port={$porta};dbname={$nome}", $usuario, $senha, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
}

function testarPersistenciaCliente(Closure $teste): void
{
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

function uuidPersistenciaCliente(PDO $banco): string
{
    return (string) $banco->query('SELECT gen_random_uuid()')->fetchColumn();
}

/** @param array<string, scalar|null> $dados */
function inserirPersistenciaCliente(PDO $banco, string $tabela, array $dados): void
{
    $colunas = implode(', ', array_keys($dados));
    $parametros = implode(', ', array_fill(0, count($dados), '?'));
    $banco->prepare("INSERT INTO {$tabela} ({$colunas}) VALUES ({$parametros})")->execute(array_values($dados));
}

/** @return array<string, string> */
function prepararPersistenciaCliente(PDO $banco, string $nome = 'A'): array
{
    $ids = [
        'contratante' => uuidPersistenciaCliente($banco),
        'unidade' => uuidPersistenciaCliente($banco),
        'outra_unidade' => uuidPersistenciaCliente($banco),
        'usuario' => uuidPersistenciaCliente($banco),
        'situacao_ativa' => uuidPersistenciaCliente($banco),
        'situacao_bloqueada' => uuidPersistenciaCliente($banco),
        'tipo_documento' => uuidPersistenciaCliente($banco),
        'pais' => uuidPersistenciaCliente($banco),
        'tipo_contato' => uuidPersistenciaCliente($banco),
        'aplicativo' => uuidPersistenciaCliente($banco),
    ];

    inserirPersistenciaCliente($banco, 'contratante', [
        'id' => $ids['contratante'],
        'nome' => "Contratante {$nome}",
    ]);
    inserirPersistenciaCliente($banco, 'unidade_organizacional', [
        'id' => $ids['unidade'],
        'contratante_id' => $ids['contratante'],
        'nome' => "Unidade {$nome}",
    ]);
    inserirPersistenciaCliente($banco, 'unidade_organizacional', [
        'id' => $ids['outra_unidade'],
        'contratante_id' => $ids['contratante'],
        'nome' => "Filial {$nome}",
    ]);
    inserirPersistenciaCliente($banco, 'usuario', [
        'id' => $ids['usuario'],
        'contratante_id' => $ids['contratante'],
        'nome' => "Usuário {$nome}",
        'identificador_login' => strtolower("usuario-{$nome}-{$ids['usuario']}"),
    ]);
    inserirPersistenciaCliente($banco, 'situacao_cliente', [
        'id' => $ids['situacao_ativa'],
        'contratante_id' => $ids['contratante'],
        'codigo' => 'ativo',
        'nome' => 'Ativo',
        'comportamento' => 'ativo',
    ]);
    inserirPersistenciaCliente($banco, 'situacao_cliente', [
        'id' => $ids['situacao_bloqueada'],
        'contratante_id' => $ids['contratante'],
        'codigo' => 'bloqueado',
        'nome' => 'Bloqueado',
        'comportamento' => 'bloqueado',
    ]);
    inserirPersistenciaCliente($banco, 'tipo_documento', [
        'id' => $ids['tipo_documento'],
        'contratante_id' => $ids['contratante'],
        'codigo' => 'cnpj',
        'nome' => 'CNPJ',
        'mascara' => '##.###.###/####-##',
    ]);
    inserirPersistenciaCliente($banco, 'pais', [
        'id' => $ids['pais'],
        'contratante_id' => $ids['contratante'],
        'nome' => 'Brasil',
        'nome_normalizado' => 'brasil',
    ]);
    inserirPersistenciaCliente($banco, 'tipo_contato', [
        'id' => $ids['tipo_contato'],
        'contratante_id' => $ids['contratante'],
        'codigo' => 'fiscal',
        'nome' => 'Fiscal',
    ]);
    inserirPersistenciaCliente($banco, 'aplicativo_comunicacao', [
        'id' => $ids['aplicativo'],
        'contratante_id' => $ids['contratante'],
        'codigo' => 'email',
        'nome' => 'E-mail',
    ]);

    return $ids;
}


/**
 * @param list<string> $operacoes
 * @return array{controlador: \Portal\Comercial\Cliente\Aplicacao\ControladorClientes, cabecalhos: array<string, string>}
 */
function prepararControladorHttpCliente(
    PDO $banco,
    array $ids,
    array $operacoes = ['consultar'],
    bool $concederOutraUnidade = false,
): array {
    $diretorio = new \Portal\Core\Seguranca\DiretorioIdentidade();
    $diretorio->criarContratante($ids['contratante'], 'Contratante HTTP');
    $diretorio->criarUnidade($ids['unidade'], $ids['contratante'], 'Unidade HTTP', null);
    $diretorio->criarUnidade($ids['outra_unidade'], $ids['contratante'], 'Outra unidade HTTP', null);
    $grupoId = uuidPersistenciaCliente($banco);
    $diretorio->criarGrupo($grupoId, $ids['contratante'], 'Clientes HTTP');
    foreach ($operacoes as $operacao) {
        $diretorio->adicionarPermissao(
            $grupoId,
            new \Portal\Core\Seguranca\Permissao('cliente', $operacao, $ids['unidade']),
        );
    }
    $diretorio->criarUsuario($ids['usuario'], $ids['contratante'], 'Usuário HTTP');
    $diretorio->vincularGrupo($ids['usuario'], $grupoId);
    $diretorio->concederUnidade($ids['usuario'], $ids['unidade']);
    if ($concederOutraUnidade) {
        $diretorio->concederUnidade($ids['usuario'], $ids['outra_unidade']);
    }

    $agora = 1_796_143_200;
    $tokens = new \Portal\Core\Seguranca\ServicoTokenJwt(
        'segredo-http-clientes-com-mais-de-32-caracteres',
        static fn (): int => $agora,
    );
    $extrator = new \Portal\Core\Seguranca\ExtratorContextoAcessoHttp($tokens, $diretorio);
    $repositorio = new \Portal\Comercial\Cliente\Infraestrutura\RepositorioClientesPdo($banco);
    $servico = new \Portal\Comercial\Cliente\Aplicacao\ServicoClientes(
        $banco,
        $repositorio,
        new \Portal\Core\Seguranca\Autorizador(),
        new \Portal\Core\Confiabilidade\RegistradorAuditoriaPdo($banco),
    );
    $controlador = new \Portal\Comercial\Cliente\Aplicacao\ControladorClientes(
        $banco,
        $servico,
        $extrator,
        static fn (): string => uuidPersistenciaCliente($banco),
        static fn (): DateTimeImmutable => new DateTimeImmutable('2026-12-01T12:00:00-03:00'),
    );
    $token = $tokens->emitir($ids['usuario'], $ids['contratante']);

    return [
        'controlador' => $controlador,
        'cabecalhos' => ['Authorization' => 'Bearer ' . $token],
    ];
}
