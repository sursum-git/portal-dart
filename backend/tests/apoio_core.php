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

    public function executar(bool $detalhado = false): int
    {
        $falhas = 0;

        foreach ($this->testes as $item) {
            try {
                ($item['teste'])();
                fwrite(STDOUT, $detalhado ? "[OK] {$item['nome']}\n" : ".");
            } catch (Throwable $erro) {
                $falhas++;
                fwrite(STDOUT, "\nFALHA: {$item['nome']}\n{$erro->getMessage()}\n");
            }
        }

        fwrite(STDOUT, sprintf(
            $detalhado ? "%d testes, %d falhas\n" : "\n%d testes, %d falhas\n",
            count($this->testes),
            $falhas,
        ));

        return $falhas === 0 ? 0 : 1;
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

