<?php

declare(strict_types=1);

namespace Portal\Core\Seguranca;

use Closure;
use InvalidArgumentException;

final class ExtratorContextoAcessoHttp
{
    /** @var Closure(string): ContextoAcesso */
    private Closure $resolverContexto;

    public function __construct(
        private readonly ServicoTokenJwt $tokens,
        DiretorioIdentidade|callable $diretorio,
    ) {
        $this->resolverContexto = $diretorio instanceof DiretorioIdentidade
            ? Closure::fromCallable([$diretorio, 'contextoDoUsuario'])
            : Closure::fromCallable($diretorio);
    }

    /** @param array<string, string|string[]> $cabecalhos */
    public function extrair(array $cabecalhos): ContextoAcesso
    {
        $autorizacao = null;
        foreach ($cabecalhos as $nome => $valor) {
            if (strcasecmp($nome, 'Authorization') === 0) {
                $autorizacao = is_array($valor) ? implode(',', $valor) : $valor;
                break;
            }
        }

        if (!is_string($autorizacao)
            || preg_match('/^\s*Bearer\s+(\S+)\s*$/iD', $autorizacao, $partes) !== 1
        ) {
            throw new TokenInvalido('Token Bearer não informado.');
        }

        $identidade = $this->tokens->validar($partes[1]);
        try {
            $contexto = ($this->resolverContexto)($identidade->usuarioId);
        } catch (InvalidArgumentException $erro) {
            throw new TokenInvalido('Identidade do token não encontrada.', previous: $erro);
        }

        if (!$contexto instanceof ContextoAcesso
            || !hash_equals(strtolower($contexto->contratanteId), strtolower($identidade->contratanteId))
        ) {
            throw new TokenInvalido('Identidade não pertence ao contratante do token.');
        }

        return $contexto;
    }
}
