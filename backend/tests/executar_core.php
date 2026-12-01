<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/apoio_core.php';

$suite = new SuiteCore();
$arquivos = glob(__DIR__ . '/Core/Fase*Test.php') ?: [];
sort($arquivos);

foreach ($arquivos as $arquivo) {
    $registrar = require $arquivo;
    $registrar($suite);
}

exit($suite->executar());

