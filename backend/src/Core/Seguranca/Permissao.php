<?php

declare(strict_types=1);

namespace Portal\Core\Seguranca;

final readonly class Permissao
{
    public function __construct(
        public string $recurso,
        public string $operacao,
        public ?string $unidadeId,
    ) {
        if ($recurso === '' || $operacao === '') {
            throw new \InvalidArgumentException('Recurso e operação são obrigatórios.');
        }
    }

    public function corresponde(string $recurso, string $operacao, string $unidadeId): bool
    {
        return ($this->recurso === $recurso || $this->recurso === '*')
            && ($this->operacao === $operacao || $this->operacao === '*')
            && ($this->unidadeId === null || $this->unidadeId === $unidadeId);
    }
}

