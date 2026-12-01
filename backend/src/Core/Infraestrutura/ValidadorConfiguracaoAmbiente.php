<?php

declare(strict_types=1);

namespace Portal\Core\Infraestrutura;

final class ValidadorConfiguracaoAmbiente
{
    /**
     * @param array<string, string|null> $variaveis
     */
    public function validar(array $variaveis): void
    {
        if (($variaveis['AMBIENTE'] ?? 'local') === 'local') {
            return;
        }

        foreach (['APP_SECRET', 'SENHA_BANCO'] as $nome) {
            if (trim((string) ($variaveis[$nome] ?? '')) === '') {
                throw new \RuntimeException(sprintf('Variável obrigatória ausente: %s', $nome));
            }
        }
    }
}
