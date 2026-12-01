<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../tests/apoio_core.php';

$fase = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT);

if ($fase === false || $fase === null || $fase < 1 || $fase > 7) {
    fwrite(STDERR, "Uso: php bin/validar-fase.php <fase de 1 a 7>\n");
    exit(2);
}

$arquivo = __DIR__ . sprintf('/../tests/Core/Fase%dTest.php', $fase);

if (!is_file($arquivo)) {
    fwrite(STDERR, "Não foi encontrado o conjunto de testes da fase {$fase}.\n");
    exit(2);
}

$suite = new SuiteCore();
$registrar = require $arquivo;
$registrar($suite);

fwrite(STDOUT, "Validação técnica da fase {$fase}\n");
exit($suite->executar(true));
