<?php

declare(strict_types=1);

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
