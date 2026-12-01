<?php

declare(strict_types=1);

$host = getenv('BANCO_HOST') ?: '127.0.0.1';
$porta = getenv('BANCO_PORTA') ?: '5432';
$nome = getenv('BANCO_NOME') ?: 'portal';
$usuario = getenv('BANCO_USUARIO') ?: 'portal';
$senha = getenv('BANCO_SENHA') ?: '';
$pdo = new \PDO(
    sprintf('pgsql:host=%s;port=%s;dbname=%s', $host, $porta, $nome),
    $usuario,
    $senha,
    [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION],
);

$arquivos = glob(__DIR__ . '/../migrations/*.sql');
sort($arquivos);

foreach ($arquivos as $arquivo) {
    $pdo->exec((string) file_get_contents($arquivo));
    fwrite(STDOUT, sprintf("Migração aplicada: %s\n", basename($arquivo)));
}
