<?php

declare(strict_types=1);

use Portal\Core\IdentidadeVisual\ControladorPublicacaoTemaVisual;
use Portal\Core\IdentidadeVisual\RepositorioTemaVisualPdo;
use Portal\Core\IdentidadeVisual\ServicoPublicacaoTemaVisual;
use Portal\Core\IdentidadeVisual\ValidadorTemaVisual;

spl_autoload_register(static function (string $classe): void {
    $prefixo = 'Portal\\';

    if (!str_starts_with($classe, $prefixo)) {
        return;
    }

    $caminho = dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($classe, strlen($prefixo))) . '.php';

    if (is_file($caminho)) {
        require_once $caminho;
    }
});

[$script, $codigoTema, $arquivoTokens] = array_pad($argv, 3, null);

if ($codigoTema === null || $arquivoTokens === null) {
    fwrite(STDERR, "Uso: php bin/publicar-tema.php <codigo-tema> <arquivo-tokens.json>\n");
    exit(1);
}

$conteudo = file_get_contents($arquivoTokens);

if ($conteudo === false) {
    throw new RuntimeException(sprintf('Arquivo de tokens não encontrado: %s.', $arquivoTokens));
}

$tokens = json_decode($conteudo, true, 512, JSON_THROW_ON_ERROR);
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
$controlador = new ControladorPublicacaoTemaVisual(
    new ServicoPublicacaoTemaVisual(new ValidadorTemaVisual(), new RepositorioTemaVisualPdo($pdo)),
);

echo json_encode($controlador->publicar($codigoTema, $tokens), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
