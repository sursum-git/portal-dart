<?php

declare(strict_types=1);

final class SuiteCore
{
    /** @var list<array{nome: string, teste: Closure}> */
    private array $testes = [];

    public function adicionar(string $nome, Closure $teste): void
    {
        $this->testes[] = ['nome' => $nome, 'teste' => $teste];
    }

    public function executar(bool $detalhado = false, ?string $arquivoJunit = null, string $nomeSuite = 'core'): int
    {
        $falhas = 0;
        $casos = [];
        foreach ($this->testes as $item) {
            $inicio = hrtime(true);
            $erroTeste = null;
            try {
                ($item['teste'])();
                fwrite(STDOUT, $detalhado ? "[OK] {$item['nome']}\n" : ".");
            } catch (Throwable $erro) {
                $erroTeste = $erro;
                $falhas++;
                fwrite(STDOUT, "\nFALHA: {$item['nome']}\n{$erro->getMessage()}\n");
            }

            if ($arquivoJunit !== null) {
                $casos[] = [
                    'nome' => $item['nome'],
                    'tempo' => (hrtime(true) - $inicio) / 1e9,
                    'erro' => $erroTeste,
                ];
            }
        }

        fwrite(STDOUT, sprintf(
            $detalhado ? "%d testes, %d falhas\n" : "\n%d testes, %d falhas\n",
            count($this->testes),
            $falhas,
        ));

        if ($arquivoJunit !== null) {
            try {
                $this->gravarRelatorioJUnit($arquivoJunit, $nomeSuite, $casos, $falhas);
            } catch (RuntimeException $erro) {
                fwrite(STDERR, $erro->getMessage() . "\n");
                return 1;
            }
        }

        return $falhas === 0 ? 0 : 1;
    }

    /** @param list<array{nome: string, tempo: float, erro: ?Throwable}> $casos */
    private function gravarRelatorioJUnit(string $arquivo, string $nome, array $casos, int $falhas): void
    {
        $escapar = static fn (string $valor): string => strtr(
            htmlspecialchars($valor, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8'),
            ["\t" => '&#9;', "\n" => '&#10;', "\r" => '&#13;'],
        );
        $nome = $escapar($nome);
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
        $xml .= sprintf(
            "<testsuites>\n  <testsuite name=\"%s\" tests=\"%d\" failures=\"%d\" time=\"%.6F\">\n",
            $nome,
            count($casos),
            $falhas,
            array_sum(array_column($casos, 'tempo')),
        );
        foreach ($casos as $caso) {
            $xml .= sprintf(
                '    <testcase name="%s" classname="%s" time="%.6F"',
                $escapar($caso['nome']),
                $nome,
                $caso['tempo'],
            );
            $erro = $caso['erro'];
            if ($erro === null) {
                $xml .= " />\n";
                continue;
            }

            $xml .= sprintf(
                ">\n      <failure message=\"%s\" type=\"%s\">%s</failure>\n    </testcase>\n",
                $escapar($erro->getMessage()),
                $escapar($erro::class),
                $escapar((string) $erro),
            );
        }
        $xml .= "  </testsuite>\n</testsuites>\n";

        $pasta = dirname($arquivo);
        if (!is_dir($pasta) && !@mkdir($pasta, 0777, true) && !is_dir($pasta)) {
            throw new RuntimeException("Não foi possível criar a pasta do relatório JUnit: {$pasta}");
        }

        $temporario = @tempnam($pasta, '.junit-');
        if ($temporario === false) {
            throw new RuntimeException("Não foi possível criar o arquivo temporário do relatório JUnit: {$arquivo}");
        }
        try {
            if (realpath(dirname($temporario)) !== realpath($pasta)
                || @file_put_contents($temporario, $xml) !== strlen($xml)
                || !@rename($temporario, $arquivo)
            ) {
                throw new RuntimeException("Não foi possível gravar o relatório JUnit: {$arquivo}");
            }
        } finally {
            if (is_file($temporario)) {
                unlink($temporario);
            }
        }
    }
}

function igual(mixed $esperado, mixed $atual, string $mensagem = ''): void
{
    if ($esperado !== $atual) {
        throw new RuntimeException($mensagem !== '' ? $mensagem : sprintf(
            'Esperado %s, recebido %s',
            var_export($esperado, true),
            var_export($atual, true),
        ));
    }
}

function verdadeiro(bool $condicao, string $mensagem = 'Condição deveria ser verdadeira'): void
{
    if (!$condicao) {
        throw new RuntimeException($mensagem);
    }
}

/** @param class-string<Throwable> $classe */
function lanca(string $classe, Closure $acao): Throwable
{
    try {
        $acao();
    } catch (Throwable $erro) {
        if ($erro instanceof $classe) {
            return $erro;
        }

        throw new RuntimeException(sprintf(
            'Esperada %s, recebida %s: %s',
            $classe,
            $erro::class,
            $erro->getMessage(),
        ));
    }

    throw new RuntimeException("Era esperada exceção {$classe}");
}
