<?php

declare(strict_types=1);

use Portal\Comercial\Cliente\Aplicacao\ControladorClientes;
use Portal\Comercial\Cliente\Aplicacao\ServicoClientes;
use Portal\Comercial\Cliente\Aplicacao\RespostaCliente;
use Portal\Comercial\Cliente\Infraestrutura\RepositorioClientesPdo;
use Portal\Core\Confiabilidade\RegistradorAuditoriaPdo;
use Portal\Core\Seguranca\Autorizador;
use Portal\Core\Seguranca\ContextoAcesso;
use Portal\Core\Seguranca\ExtratorContextoAcessoHttp;
use Portal\Core\Seguranca\Permissao;
use Portal\Core\Seguranca\ServicoTokenJwt;
use Portal\Core\Diagnostico\ControladorDiagnostico;
use Portal\Core\Diagnostico\ControladorCapacidadesCore;
use Portal\Core\IdentidadeVisual\ControladorTemaVisual;
use Portal\Core\IdentidadeVisual\RepositorioTemaVisualPdo;
use Portal\Core\IdentidadeVisual\ServicoPublicacaoTemaVisual;
use Portal\Core\IdentidadeVisual\ValidadorTemaVisual;
use Portal\Core\Observabilidade\GeradorCorrelacao;
use Portal\Core\Observabilidade\MiddlewareCorrelacao;

require_once dirname(__DIR__) . '/bootstrap.php';

$caminho = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$correlacao = $_SERVER['HTTP_X_CORRELACAO'] ?? null;
$middleware = new MiddlewareCorrelacao(new GeradorCorrelacao());

if ($caminho === '/api/clientes' || str_starts_with($caminho, '/api/clientes/')) {
    $envelope = $middleware->processar(
        $correlacao,
        static function (string $identificador) use ($metodo, $caminho): array {
            try {
                $tokens = ServicoTokenJwt::doAmbiente();
                $conteudo = file_get_contents('php://input');
                $corpo = [];
                if (is_string($conteudo) && $conteudo !== '') {
                    $objeto = json_decode($conteudo, false, 64, JSON_THROW_ON_ERROR);
                    if (!$objeto instanceof \stdClass) {
                        throw new \JsonException();
                    }
                    $corpo = get_object_vars($objeto);
                    // Uma lista JSON e um objeto vazio têm tipos distintos na entrada.
                    // Somente os objetos que são itens das listas viram mapas de campos.
                    foreach ($corpo as $campo => $valor) {
                        if (is_array($valor)) {
                            $corpo[$campo] = array_map(static fn (mixed $item): mixed =>
                                $item instanceof \stdClass ? get_object_vars($item) : $item, $valor);
                        }
                    }
                }
                $pdo = new \PDO(
                    sprintf(
                        'pgsql:host=%s;port=%s;dbname=%s',
                        getenv('BANCO_HOST') ?: '127.0.0.1',
                        getenv('BANCO_PORTA') ?: '5432',
                        getenv('BANCO_NOME') ?: 'portal',
                    ),
                    getenv('BANCO_USUARIO') ?: 'portal',
                    getenv('BANCO_SENHA') ?: '',
                    [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION],
                );
                $resolverContexto = static function (string $usuarioId) use ($pdo): ContextoAcesso {
                    $usuario = $pdo->prepare(
                        'SELECT id, contratante_id, versao_autorizacao
                           FROM usuario WHERE id = :id AND ativo',
                    );
                    $usuario->execute(['id' => $usuarioId]);
                    $linha = $usuario->fetch(\PDO::FETCH_ASSOC);
                    if ($linha === false) {
                        throw new \InvalidArgumentException('Usuário inexistente ou inativo.');
                    }

                    $unidades = $pdo->prepare(
                        'SELECT uu.unidade_id
                           FROM usuario_unidade uu
                           JOIN unidade_organizacional u
                             ON u.contratante_id = uu.contratante_id AND u.id = uu.unidade_id
                          WHERE uu.contratante_id = :contratante AND uu.usuario_id = :usuario AND u.ativo
                          ORDER BY uu.unidade_id',
                    );
                    $unidades->execute(['contratante' => $linha['contratante_id'], 'usuario' => $usuarioId]);
                    $permissoes = $pdo->prepare(
                        'SELECT pg.recurso, pg.operacao, pg.unidade_id
                           FROM usuario_grupo ug
                           JOIN permissao_grupo pg
                             ON pg.contratante_id = ug.contratante_id AND pg.grupo_id = ug.grupo_id
                          WHERE ug.contratante_id = :contratante AND ug.usuario_id = :usuario
                          ORDER BY pg.recurso, pg.operacao, pg.unidade_id',
                    );
                    $permissoes->execute(['contratante' => $linha['contratante_id'], 'usuario' => $usuarioId]);

                    return new ContextoAcesso(
                        (string) $linha['id'],
                        (string) $linha['contratante_id'],
                        array_map('strval', $unidades->fetchAll(\PDO::FETCH_COLUMN)),
                        array_map(
                            static fn (array $item): Permissao => new Permissao(
                                (string) $item['recurso'],
                                (string) $item['operacao'],
                                $item['unidade_id'] === null ? null : (string) $item['unidade_id'],
                            ),
                            $permissoes->fetchAll(\PDO::FETCH_ASSOC),
                        ),
                        (int) $linha['versao_autorizacao'],
                    );
                };

                $controlador = new ControladorClientes(
                    $pdo,
                    new ServicoClientes(
                        $pdo,
                        new RepositorioClientesPdo($pdo),
                        new Autorizador(),
                        new RegistradorAuditoriaPdo($pdo),
                    ),
                    new ExtratorContextoAcessoHttp(
                        $tokens,
                        $resolverContexto,
                    ),
                    static fn (): string => (string) $pdo->query('SELECT gen_random_uuid()')->fetchColumn(),
                    static fn (): \DateTimeImmutable => new \DateTimeImmutable(),
                );
                $cabecalhos = function_exists('getallheaders') ? getallheaders() : [];
                foreach ($_SERVER as $nome => $valor) {
                    if (str_starts_with($nome, 'HTTP_') && is_string($valor)) {
                        $normalizado = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($nome, 5)))));
                        $cabecalhos[$normalizado] = $valor;
                    }
                }
                $resposta = $controlador->rotear($metodo, $caminho, $cabecalhos, $_GET, $corpo, $identificador);
            } catch (\JsonException) {
                $resposta = RespostaCliente::erro(400, 'json_invalido', 'Corpo JSON inválido.', $identificador);
            } catch (\Throwable) {
                $resposta = RespostaCliente::erro(503, 'servico_indisponivel', 'Serviço de Clientes indisponível.', $identificador);
            }
            return ['status' => $resposta->status, 'cabecalhos' => $resposta->cabecalhos, 'corpo' => $resposta->corpo];
        },
        static function (array $evento): void {
            error_log((string) json_encode($evento, JSON_THROW_ON_ERROR));
        },
    );
    $resposta = $envelope['corpo'];
    http_response_code($resposta['status']);
    foreach ($resposta['cabecalhos'] as $nome => $valor) {
        header($nome . ': ' . $valor);
    }
    echo json_encode($resposta['corpo'], JSON_THROW_ON_ERROR);
    return;
}

if ($metodo === 'GET' && $caminho === '/api/diagnostico') {
    $controlador = new ControladorDiagnostico(getenv('VERSAO_APLICACAO') ?: 'desenvolvimento');
    $resposta = $middleware->processar(
        $correlacao,
        static fn (string $identificador): array => $controlador->consultar($identificador),
        static function (array $evento): void {
            error_log((string) json_encode($evento, JSON_THROW_ON_ERROR));
        },
    );

    header('Content-Type: application/json; charset=utf-8');
    header('X-Correlacao: ' . $resposta['cabecalhos']['X-Correlacao']);
    echo json_encode($resposta['corpo'], JSON_THROW_ON_ERROR);

    return;
}

if ($metodo === 'GET' && $caminho === '/api/core/capacidades') {
    $controlador = new ControladorCapacidadesCore();
    $resposta = $middleware->processar(
        $correlacao,
        static fn (string $identificador): array => $controlador->consultar($identificador),
        static function (array $evento): void {
            error_log((string) json_encode($evento, JSON_THROW_ON_ERROR));
        },
    );

    header('Content-Type: application/json; charset=utf-8');
    header('X-Correlacao: ' . $resposta['cabecalhos']['X-Correlacao']);
    echo json_encode($resposta['corpo'], JSON_THROW_ON_ERROR);

    return;
}

if ($metodo === 'GET' && preg_match('#^/api/temas-visuais/([a-z0-9]+(?:-[a-z0-9]+)*)$#', $caminho, $correspondencia) === 1) {
    $pdo = new \PDO(
        sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            getenv('BANCO_HOST') ?: '127.0.0.1',
            getenv('BANCO_PORTA') ?: '5432',
            getenv('BANCO_NOME') ?: 'portal',
        ),
        getenv('BANCO_USUARIO') ?: 'portal',
        getenv('BANCO_SENHA') ?: '',
        [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION],
    );
    $controlador = new ControladorTemaVisual(
        new ServicoPublicacaoTemaVisual(new ValidadorTemaVisual(), new RepositorioTemaVisualPdo($pdo)),
    );
    $resposta = $middleware->processar(
        $correlacao,
        static function (string $identificador) use ($controlador, $correspondencia): array {
            $tema = $controlador->consultar($correspondencia[1]);

            return $tema ?? ['situacao' => 'nao_encontrado'];
        },
        static function (array $evento): void {
            error_log((string) json_encode($evento, JSON_THROW_ON_ERROR));
        },
    );

    if ($resposta['corpo']['situacao'] ?? null === 'nao_encontrado') {
        http_response_code(404);
    }

    header('Access-Control-Allow-Origin: *');
    header('Content-Type: application/json; charset=utf-8');
    header('X-Correlacao: ' . $resposta['cabecalhos']['X-Correlacao']);
    echo json_encode($resposta['corpo'], JSON_THROW_ON_ERROR);

    return;
}

if ($metodo !== 'GET') {
    http_response_code(405);
} else {
    http_response_code(404);
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode(['situacao' => 'nao_encontrado'], JSON_THROW_ON_ERROR);
