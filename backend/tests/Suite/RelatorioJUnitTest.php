<?php

declare(strict_types=1);

return static function (SuiteCore $suite): void {
    $executarSubsuite = static function (string $arquivo, string $cenario): array {
        $codigo = <<<'PHP'
            require $argv[1];
            $arquivo = $argv[2];
            $mista = $argv[3] === 'mista';
            $suite = new SuiteCore();
            $suite->adicionar('sucesso & "ação"', static function () use ($arquivo, $mista): void {
                if ($mista) {
                    verdadeiro(!file_exists($arquivo), 'O relatório apareceu antes de concluir os testes.');
                }
            });
            if ($mista) {
                $suite->adicionar("falha <'intencional'>", static function (): void {
                    throw new RuntimeException('mensagem <inválida> & "detalhe"');
                });
            }
            exit($suite->executar(false, $arquivo, 'regressão <&>'));
            PHP;

        $processo = proc_open(
            [PHP_BINARY, '-r', $codigo, dirname(__DIR__) . '/apoio_core.php', $arquivo, $cenario],
            [1 => ['pipe', 'w'], 2 => ['redirect', 1]],
            $fluxos,
        );
        if (!is_resource($processo)) {
            throw new RuntimeException('Não foi possível iniciar a subsuíte.');
        }

        $saida = stream_get_contents($fluxos[1]);
        fclose($fluxos[1]);

        return [proc_close($processo), $saida];
    };

    $suite->adicionar('JUnit relata sucesso e falha e publica por substituição atômica', static function () use ($executarSubsuite): void {
        $pasta = sys_get_temp_dir() . '/portal-junit-' . bin2hex(random_bytes(8));
        verdadeiro(mkdir($pasta), 'Não foi possível criar a pasta de teste.');
        $arquivo = $pasta . '/relatorio.xml';
        $anterior = $pasta . '/anterior.xml';

        try {
            [$codigo, $saida] = $executarSubsuite($arquivo, 'mista');
            igual(1, $codigo, $saida);
            verdadeiro(is_file($arquivo), 'A subsuíte com falha não gerou o relatório JUnit.');
            $conteudo = file_get_contents($arquivo);
            verdadeiro(str_contains($conteudo, 'encoding="UTF-8"'), 'O relatório não declarou UTF-8.');
            $xml = simplexml_load_string($conteudo);
            verdadeiro($xml !== false, 'JUnit inválido.');
            $subsuite = $xml->testsuite;
            igual('2', (string) $subsuite['tests']);
            igual('1', (string) $subsuite['failures']);
            igual('regressão <&>', (string) $subsuite['name']);
            igual('sucesso & "ação"', (string) $subsuite->testcase[0]['name']);
            igual("falha <'intencional'>", (string) $subsuite->testcase[1]['name']);
            igual('mensagem <inválida> & "detalhe"', (string) $subsuite->testcase[1]->failure['message']);

            verdadeiro(link($arquivo, $anterior), 'Não foi possível guardar um vínculo para o arquivo anterior.');
            [$codigo, $saida] = $executarSubsuite($arquivo, 'sucesso');
            igual(0, $codigo, $saida);
            $xml = simplexml_load_file($arquivo);
            verdadeiro($xml !== false, 'JUnit de sucesso inválido.');
            igual('1', (string) $xml->testsuite['tests']);
            igual('0', (string) $xml->testsuite['failures']);
            igual(0, count($xml->testsuite->testcase->failure));
            igual($conteudo, file_get_contents($anterior), 'O relatório anterior foi sobrescrito no lugar.');
            igual(['anterior.xml', 'relatorio.xml'], array_values(array_diff(scandir($pasta), ['.', '..'])), 'Sobrou um arquivo temporário de JUnit.');
        } finally {
            foreach (array_diff(scandir($pasta), ['.', '..']) as $temporario) {
                unlink($pasta . '/' . $temporario);
            }
            rmdir($pasta);
        }
    });
};
