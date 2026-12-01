<?php

declare(strict_types=1);

namespace Portal\Core\Seguranca;

final readonly class CredenciaisSessao
{
    public function __construct(public string $tokenAcesso, public string $tokenRenovacao)
    {
    }
}

