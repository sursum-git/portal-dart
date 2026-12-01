<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/apoio_core.php';

$padroes = [
    'core' => 'Core/Fase*Test.php',
    'suite' => 'Suite/*Test.php',
    'cliente' => 'Cliente/*Test.php',
];
$nomeGrupo = 'todos';
$arquivoJunit = null;

foreach (array_slice($argv, 1) as $argumento) {
    if (str_starts_with($argumento, '--grupo=')) {
        $nomeGrupo = substr($argumento, strlen('--grupo='));
        if ($nomeGrupo === 'todos' || array_key_exists($nomeGrupo, $padroes)) {
            continue;
        }
    } elseif (str_starts_with($argumento, '--junit=') && $argumento !== '--junit=') {
        $arquivoJunit = substr($argumento, strlen('--junit='));
        continue;
    }

    fwrite(STDERR, "Uso: php tests/executar_regressao.php --grupo=core|suite|cliente|todos [--junit=<arquivo>]\n");
    exit(2);
}

$suite = new SuiteCore();
$padroesSelecionados = $nomeGrupo === 'todos' ? $padroes : [$padroes[$nomeGrupo]];
foreach ($padroesSelecionados as $padrao) {
    foreach (glob(__DIR__ . '/' . $padrao) ?: [] as $arquivo) {
        try {
            $registrar = require $arquivo;
            $registrar($suite);
        } catch (Throwable $erro) {
            $suite->adicionar('Registro de ' . basename($arquivo), static function () use ($erro): void {
                throw $erro;
            });
        }
    }
}

exit($suite->executar(arquivoJunit: $arquivoJunit, nomeSuite: $nomeGrupo));
