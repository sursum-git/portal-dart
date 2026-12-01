<?php

declare(strict_types=1);

use Portal\Comercial\Cliente\Aplicacao\ComandoCriarCliente;
use Portal\Comercial\Cliente\Aplicacao\ServicoClientes;
use Portal\Comercial\Cliente\Dominio\EnderecoCliente;
use Portal\Comercial\Cliente\Dominio\SituacaoCliente;
use Portal\Comercial\Cliente\Infraestrutura\RepositorioClientesPdo;
use Portal\Core\Confiabilidade\MetadadosOperacao;
use Portal\Core\Confiabilidade\RegistradorAuditoriaPdo;
use Portal\Core\Seguranca\Autorizador;
use Portal\Core\Seguranca\ContextoAcesso;
use Portal\Core\Seguranca\Permissao;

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

function servicoPersistenciaCliente(PDO $banco): ServicoClientes
{
    return new ServicoClientes($banco, new RepositorioClientesPdo($banco), new Autorizador(), new RegistradorAuditoriaPdo($banco));
}

function perfilPersistenciaCliente(array $ids, array $operacoes, ?string $unidade = null): ContextoAcesso
{
    $unidade ??= $ids['unidade'];
    $permissoes = array_map(static fn (string $op) => new Permissao('cliente', $op, $unidade), $operacoes);
    return new ContextoAcesso($ids['usuario'], $ids['contratante'], [$unidade], $permissoes, 1);
}

function cenarioServicoCliente(PDO $banco, array $ids): array
{
    $servico = servicoPersistenciaCliente($banco);
    $id = uuidPersistenciaCliente($banco);
    $meta = new MetadadosOperacao('cadastro', uuidPersistenciaCliente($banco), 'portal');
    $servico->criar(perfilPersistenciaCliente($ids, ['criar']), new ComandoCriarCliente(
        $id, $ids['contratante'], $ids['unidade'], 'Matriz', 'Matriz Ltda',
        SituacaoCliente::criar($ids['situacao_ativa'], 'ativo', 'ativo'),
    ), $meta);
    return [$servico, $id, $meta];
}

function historicoPersistenciaCliente(PDO $banco, string $id): array
{
    $consulta = $banco->prepare('SELECT antes, depois, versao_anterior, versao_nova FROM auditoria_alteracao WHERE registro_id = ? ORDER BY versao_nova');
    $consulta->execute([$id]);
    $linhas = $consulta->fetchAll(PDO::FETCH_ASSOC);
    foreach ($linhas as &$linha) {
        foreach (['antes', 'depois'] as $campo) {
            $linha[$campo] = json_decode($linha[$campo], true, flags: JSON_THROW_ON_ERROR);
        }
    }
    return $linhas;
}

function enderecoPersistenciaCliente(array $ids, string $cliente, string $id, DateTimeImmutable $inicio, string $rua): EnderecoCliente
{
    return new EnderecoCliente($id, $ids['contratante'], $cliente, $ids['pais'], null, null, null,
        null, $rua, '10', null, false, false, null, null, $inicio, null, 'portal');
}

/** Cenário confirmado para que as duas conexões vejam a mesma base. */
function testarClienteEmDuasConexoes(Closure $teste): void
{
    $banco = conectarBancoPersistenciaCliente();
    $observador = conectarBancoPersistenciaCliente();
    $banco->beginTransaction();
    try {
        $ids = prepararPersistenciaCliente($banco);
        $banco->commit();
        try {
            $teste($banco, $observador, $ids);
        } finally {
            if ($banco->inTransaction()) {
                $banco->rollBack();
            }
            if ($observador->inTransaction()) {
                $observador->rollBack();
            }
            $banco->beginTransaction();
            foreach (['auditoria_alteracao', 'cliente_unidade', 'cliente', 'tipo_documento', 'pais',
                      'tipo_contato', 'aplicativo_comunicacao', 'situacao_cliente', 'usuario', 'unidade_organizacional'] as $tabela) {
                $banco->prepare("DELETE FROM {$tabela} WHERE contratante_id = ?")->execute([$ids['contratante']]);
            }
            $banco->prepare('DELETE FROM contratante WHERE id = ?')->execute([$ids['contratante']]);
            $banco->commit();
        }
    } finally {
        if ($banco->inTransaction()) {
            $banco->rollBack();
        }
    }
}

/** Intercala uma gravação real imediatamente depois da consulta da raiz. */
final class LeituraIntercaladaCliente extends PDOStatement
{
    protected function __construct(private readonly Closure $aposConsulta) {}

    public function execute(?array $params = null): bool
    {
        $resultado = parent::execute($params);
        ($this->aposConsulta)($this->queryString);
        return $resultado;
    }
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
