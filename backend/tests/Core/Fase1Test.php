<?php

declare(strict_types=1);

use Portal\Core\Seguranca\AcessoNegado;
use Portal\Core\Seguranca\Autorizador;
use Portal\Core\Seguranca\DiretorioIdentidade;
use Portal\Core\Seguranca\Permissao;
use Portal\Core\Seguranca\RepositorioRefreshTokenEmMemoria;
use Portal\Core\Seguranca\ServicoSessao;
use Portal\Core\Seguranca\ServicoTokenJwt;
use Portal\Core\Seguranca\TokenInvalido;

return static function (SuiteCore $suite): void {
    $suite->adicionar('Fase 1 isola organização e autorização por unidade', static function (): void {
        $diretorio = new DiretorioIdentidade();
        $diretorio->criarContratante('c1', 'Contratante 1');
        $diretorio->criarContratante('c2', 'Contratante 2');
        $diretorio->criarUnidade('u1', 'c1', 'Matriz', null);
        $diretorio->criarUnidade('u2', 'c1', 'Filial', 'u1');
        $diretorio->criarUnidade('x1', 'c2', 'Outra matriz', null);

        lanca(InvalidArgumentException::class, static fn () => $diretorio->criarUnidade('x2', 'c2', 'Inválida', 'u1'));

        $diretorio->criarGrupo('g1', 'c1', 'Vendedores');
        $diretorio->adicionarPermissao('g1', new Permissao('clientes', 'consultar', 'u2'));
        $diretorio->criarUsuario('p1', 'c1', 'Pessoa 1');
        $diretorio->vincularGrupo('p1', 'g1');
        $diretorio->concederUnidade('p1', 'u2');

        $contexto = $diretorio->contextoDoUsuario('p1');
        $autorizador = new Autorizador();
        $autorizador->exigir($contexto, 'clientes', 'consultar', 'c1', 'u2');
        lanca(AcessoNegado::class, static fn () => $autorizador->exigir($contexto, 'clientes', 'consultar', 'c2', 'x1'));
        lanca(AcessoNegado::class, static fn () => $autorizador->exigir($contexto, 'clientes', 'alterar', 'c1', 'u2'));
    });

    $suite->adicionar('Fase 1 valida JWT, expiração, rotação de refresh e revogação imediata', static function (): void {
        $agora = 1_800_000_000;
        $diretorio = new DiretorioIdentidade();
        $diretorio->criarContratante('c1', 'Contratante 1');
        $diretorio->criarUnidade('u1', 'c1', 'Matriz', null);
        $diretorio->criarGrupo('g1', 'c1', 'Operadores');
        $diretorio->adicionarPermissao('g1', new Permissao('painel', 'consultar', null));
        $diretorio->criarUsuario('p1', 'c1', 'Pessoa 1');
        $diretorio->vincularGrupo('p1', 'g1');
        $diretorio->concederUnidade('p1', 'u1');

        $tokens = new ServicoTokenJwt('segredo-com-mais-de-32-caracteres-para-testes', static fn (): int => $agora);
        $sessoes = new ServicoSessao(
            $tokens,
            new RepositorioRefreshTokenEmMemoria(static fn (): int => $agora),
            $diretorio->contextoDoUsuario(...),
            static fn (): int => $agora,
        );

        $credenciais = $sessoes->iniciar('p1', 'c1');
        $contexto = $sessoes->autenticar($credenciais->tokenAcesso);
        (new Autorizador())->exigir($contexto, 'painel', 'consultar', 'c1', 'u1');

        $renovadas = $sessoes->renovar($credenciais->tokenRenovacao);
        verdadeiro($renovadas->tokenAcesso !== $credenciais->tokenAcesso);
        lanca(TokenInvalido::class, static fn () => $sessoes->renovar($credenciais->tokenRenovacao));

        $diretorio->removerPermissao('g1', 'painel', 'consultar', null);
        $contextoAtual = $sessoes->autenticar($renovadas->tokenAcesso);
        lanca(AcessoNegado::class, static fn () => (new Autorizador())->exigir($contextoAtual, 'painel', 'consultar', 'c1', 'u1'));

        $partes = explode('.', $renovadas->tokenAcesso);
        $partes[1] = rtrim(strtr(base64_encode('{"sub":"invasor"}'), '+/', '-_'), '=');
        lanca(TokenInvalido::class, static fn () => $tokens->validar(implode('.', $partes)));

        $relogioExpiracao = 1_800_000_000;
        $tokensComExpiracao = new ServicoTokenJwt(
            'segredo-com-mais-de-32-caracteres-para-expiracao',
            static function () use (&$relogioExpiracao): int {
                return $relogioExpiracao;
            },
        );
        $tokenCurto = $tokensComExpiracao->emitir('p1', 'c1', 1);
        $relogioExpiracao++;
        lanca(TokenInvalido::class, static fn () => $tokensComExpiracao->validar($tokenCurto));
    });

    $suite->adicionar('Fase 1 banco reforça vínculos dentro do mesmo contratante', static function (): void {
        $sql = (string) file_get_contents(__DIR__ . '/../../migrations/002_criar_seguranca.sql');
        verdadeiro(str_contains(
            $sql,
            'FOREIGN KEY (contratante_id, superior_id) REFERENCES unidade_organizacional (contratante_id, id)',
        ));
        verdadeiro(str_contains(
            $sql,
            'FOREIGN KEY (contratante_id, usuario_id) REFERENCES usuario (contratante_id, id)',
        ));
        verdadeiro(str_contains(
            $sql,
            'FOREIGN KEY (contratante_id, grupo_id) REFERENCES grupo_acesso (contratante_id, id)',
        ));

        foreach (glob(__DIR__ . '/../../migrations/00[3-8]_*.sql') ?: [] as $migracao) {
            $conteudo = (string) file_get_contents($migracao);
            verdadeiro(
                !str_contains($conteudo, 'REFERENCES usuario(id)'),
                basename($migracao) . ' possui vínculo de usuário sem contratante',
            );
        }
    });
};

