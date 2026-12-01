<?php

declare(strict_types=1);

use Portal\Comercial\Cliente\Dominio\AplicativoComunicacao;
use Portal\Comercial\Cliente\Dominio\ContatoCliente;
use Portal\Comercial\Cliente\Dominio\ServicoContatosCliente;
use Portal\Comercial\Cliente\Dominio\TipoContato;

return static function (SuiteCore $suite): void {
    $uuid = static fn (int $n): string => sprintf('abcdefab-0000-4000-8000-%012d', $n);
    $inicio = new DateTimeImmutable('2026-01-01T00:00:00Z');
    $troca = new DateTimeImmutable('2026-02-01T00:00:00Z');
    $fim = new DateTimeImmutable('2026-03-01T00:00:00Z');
    $tipo = static fn (int $id, string $codigo, bool $ativo = true): TipoContato =>
        new TipoContato($uuid($id), $uuid(2), $codigo, ucfirst($codigo), $ativo);
    $aplicativo = static fn (int $id, string $codigo, bool $ativo = true): AplicativoComunicacao =>
        new AplicativoComunicacao($uuid($id), $uuid(2), $codigo, ucfirst($codigo), $ativo);
    $fiscal = $tipo(10, 'fiscal');
    $comercial = $tipo(11, 'comercial');
    $financeiro = $tipo(12, 'financeiro');
    $email = $aplicativo(20, 'email');
    $whatsapp = $aplicativo(21, 'whatsapp');
    $associar = static fn (TipoContato $tipo, bool $principal = false): array => [
        'tipo' => $tipo,
        'principal' => $principal,
    ];
    $dados = [
        'id' => $uuid(1),
        'contratanteId' => $uuid(2),
        'clienteId' => $uuid(3),
        'meio' => 'email',
        'valor' => 'fiscal@cliente.test',
        'inicioEm' => $inicio,
        'fimEm' => null,
        'origem' => 'portal',
        'tipos' => [$associar($fiscal, true)],
        'aplicativos' => [$email],
    ];
    $contato = static fn (array $mudancas = []): ContatoCliente =>
        new ContatoCliente(...array_replace($dados, $mudancas));

    $suite->adicionar('Contato representa exatamente um meio e um valor', static function () use ($contato, $dados): void {
        $registro = $contato();
        foreach ($dados as $campo => $valor) {
            igual($valor, $registro->$campo, $campo);
        }

        foreach ([
            ['meio' => ''],
            ['meio' => " 	 "],
            ['valor' => ''],
            ['valor' => " 
 "],
            ['id' => 'inválido'],
            ['contratanteId' => 'inválido'],
            ['clienteId' => 'inválido'],
        ] as $mudancas) {
            lanca(InvalidArgumentException::class, static fn () => $contato($mudancas));
        }
    });

    $suite->adicionar('REG-CLI-021: um contato preserva várias finalidades simultâneas', static function () use ($contato, $associar, $fiscal, $comercial, $financeiro): void {
        $tipos = [$associar($fiscal, true), $associar($comercial), $associar($financeiro)];
        $registro = $contato(['tipos' => $tipos]);
        igual($tipos, $registro->tipos);
        igual(true, $registro->possuiTipo($fiscal->id));
        igual(true, $registro->possuiTipo($comercial->id));
        igual(true, $registro->possuiTipo($financeiro->id));
        igual(3, count(array_unique(array_map(static fn (array $vinculo): string => $vinculo['tipo']->id, $registro->tipos))));
    });

    $suite->adicionar('REG-CLI-022: vários aplicativos não duplicam o contato', static function () use ($contato, $email, $whatsapp): void {
        $registro = $contato(['aplicativos' => [$email, $whatsapp]]);
        igual($contato()->id, $registro->id);
        igual([$email, $whatsapp], $registro->aplicativos);
        igual(true, $registro->possuiAplicativo($email->id));
        igual(true, $registro->possuiAplicativo($whatsapp->id));
    });

    $suite->adicionar('Finalidades e aplicativos duplicados ou de outro contratante são recusados', static function () use ($uuid, $contato, $associar, $fiscal, $email): void {
        $tipoAlheio = new TipoContato($uuid(30), $uuid(99), 'fiscal', 'Fiscal', true);
        $aplicativoAlheio = new AplicativoComunicacao($uuid(31), $uuid(99), 'email', 'E-mail', true);
        foreach ([
            ['tipos' => [$associar($fiscal), $associar($fiscal)]],
            ['aplicativos' => [$email, $email]],
            ['tipos' => [$associar($tipoAlheio)]],
            ['aplicativos' => [$aplicativoAlheio]],
        ] as $mudancas) {
            lanca(InvalidArgumentException::class, static fn () => $contato($mudancas));
        }
    });

    $suite->adicionar('Catálogos inativos continuam associados ao histórico', static function () use ($tipo, $aplicativo, $contato, $associar): void {
        $tipoInativo = $tipo(40, 'fiscal_antigo', false);
        $aplicativoInativo = $aplicativo(41, 'rede_antiga', false);
        $original = $contato([
            'tipos' => [$associar($tipoInativo, true)],
            'aplicativos' => [$aplicativoInativo],
        ]);
        $corrigido = (new ServicoContatosCliente())->corrigir($original, ['valor' => 'novo@cliente.test']);
        igual(false, $corrigido->tipos[0]['tipo']->ativo);
        igual(false, $corrigido->aplicativos[0]->ativo);
        igual($original->tipos, $corrigido->tipos);
        igual($original->aplicativos, $corrigido->aplicativos);
    });

    $suite->adicionar('Catálogos validam identidade, código e nome sem apagar a situação', static function () use ($uuid): void {
        foreach ([
            static fn () => new TipoContato('x', $uuid(2), 'fiscal', 'Fiscal', true),
            static fn () => new TipoContato($uuid(10), 'x', 'fiscal', 'Fiscal', true),
            static fn () => new TipoContato($uuid(10), $uuid(2), ' ', 'Fiscal', true),
            static fn () => new TipoContato($uuid(10), $uuid(2), 'fiscal', ' ', true),
            static fn () => new AplicativoComunicacao('x', $uuid(2), 'email', 'E-mail', true),
            static fn () => new AplicativoComunicacao($uuid(20), 'x', 'email', 'E-mail', true),
            static fn () => new AplicativoComunicacao($uuid(20), $uuid(2), ' ', 'E-mail', true),
            static fn () => new AplicativoComunicacao($uuid(20), $uuid(2), 'email', ' ', true),
        ] as $criar) {
            lanca(InvalidArgumentException::class, $criar);
        }
    });

    $suite->adicionar('REG-CLI-031: todos os contatos vigentes da finalidade são destinatários', static function () use ($uuid, $contato, $associar, $fiscal, $comercial): void {
        $inicioVigente = new DateTimeImmutable('-2 days');
        $fimEncerrado = new DateTimeImmutable('-1 day');
        $inicioFuturo = new DateTimeImmutable('+1 day');
        $primeiro = $contato(['inicioEm' => $inicioVigente, 'tipos' => [$associar($fiscal, true)]]);
        $segundo = $contato(['id' => $uuid(4), 'valor' => 'fiscal2@cliente.test', 'inicioEm' => $inicioVigente, 'tipos' => [$associar($fiscal)]]);
        $outroTipo = $contato(['id' => $uuid(5), 'inicioEm' => $inicioVigente, 'tipos' => [$associar($comercial, true)]]);
        $encerrado = $contato(['id' => $uuid(6), 'inicioEm' => $inicioVigente, 'fimEm' => $fimEncerrado, 'tipos' => [$associar($fiscal)]]);
        $futuro = $contato(['id' => $uuid(7), 'inicioEm' => $inicioFuturo, 'tipos' => [$associar($fiscal)]]);
        $servico = new ServicoContatosCliente();

        igual([$primeiro, $segundo], $servico->destinatarios([$primeiro, $segundo, $outroTipo, $encerrado, $futuro], $fiscal->id));
        igual([$primeiro], $servico->destinatarios([$primeiro, $segundo], strtoupper($fiscal->id), true));
    });

    $suite->adicionar('Seleção exclusiva exige exatamente um principal vigente', static function () use ($uuid, $contato, $associar, $fiscal): void {
        $inicioVigente = new DateTimeImmutable('-2 days');
        $semPrincipal = $contato(['inicioEm' => $inicioVigente, 'tipos' => [$associar($fiscal)]]);
        $principalUm = $contato(['inicioEm' => $inicioVigente, 'tipos' => [$associar($fiscal, true)]]);
        $principalDois = $contato(['id' => $uuid(4), 'inicioEm' => $inicioVigente, 'tipos' => [$associar($fiscal, true)]]);
        $servico = new ServicoContatosCliente();

        lanca(InvalidArgumentException::class, static fn () => $servico->destinatarios([$semPrincipal], $fiscal->id, true));
        lanca(InvalidArgumentException::class, static fn () => $servico->destinatarios([$principalUm, $principalDois], $fiscal->id, true));
        lanca(InvalidArgumentException::class, static fn () => $servico->destinatarios([], $fiscal->id, true));
    });

    $suite->adicionar('A seleção de destinatários muda exatamente no instante da substituição', static function () use ($uuid, $contato, $troca, $fiscal): void {
        $servico = new ServicoContatosCliente();
        $novo = $contato(['id' => $uuid(4), 'inicioEm' => $troca]);
        $contatos = $servico->substituir($contato(), $novo);
        [$encerrado, $sucessor] = $contatos;
        $antesDaTroca = $troca->modify('-1 microsecond');

        igual(
            [$encerrado->id],
            array_column($servico->destinatarios($contatos, $fiscal->id, false, $antesDaTroca), 'id'),
        );
        igual(
            [$sucessor->id],
            array_column($servico->destinatarios($contatos, $fiscal->id, true, $troca), 'id'),
        );
    });

    $suite->adicionar('Definir principal altera só a finalidade escolhida e preserva os aplicativos', static function () use ($uuid, $contato, $associar, $fiscal, $comercial, $email, $whatsapp): void {
        $primeiro = $contato([
            'tipos' => [$associar($fiscal, true), $associar($comercial, true)],
            'aplicativos' => [$email, $whatsapp],
        ]);
        $segundo = $contato([
            'id' => $uuid(4),
            'tipos' => [$associar($fiscal), $associar($comercial)],
            'aplicativos' => [$email],
        ]);

        [$anterior, $novo] = (new ServicoContatosCliente())->definirPrincipal([$primeiro, $segundo], strtoupper($segundo->id), $fiscal->id);
        igual(false, $anterior->ehPrincipal($fiscal->id));
        igual(true, $anterior->ehPrincipal($comercial->id));
        igual(true, $novo->ehPrincipal($fiscal->id));
        igual(false, $novo->ehPrincipal($comercial->id));
        igual([$email, $whatsapp], $anterior->aplicativos);
        igual([$email], $novo->aplicativos);
        igual(true, $primeiro->ehPrincipal($fiscal->id));
    });

    $suite->adicionar('Definir principal exige alvo vinculado e contatos do mesmo titular', static function () use ($uuid, $contato, $associar, $fiscal, $comercial): void {
        $fiscalContato = $contato(['tipos' => [$associar($fiscal)]]);
        $comercialContato = $contato(['id' => $uuid(4), 'tipos' => [$associar($comercial)]]);
        $clienteAlheio = $contato(['id' => $uuid(5), 'clienteId' => $uuid(90)]);
        $contratanteAlheio = $contato(['id' => $uuid(6), 'contratanteId' => $uuid(91), 'tipos' => [], 'aplicativos' => []]);
        $servico = new ServicoContatosCliente();

        lanca(InvalidArgumentException::class, static fn () => $servico->definirPrincipal([$fiscalContato, $comercialContato], $comercialContato->id, $fiscal->id));
        lanca(InvalidArgumentException::class, static fn () => $servico->definirPrincipal([$fiscalContato], $uuid(99), $fiscal->id));
        lanca(InvalidArgumentException::class, static fn () => $servico->definirPrincipal([$fiscalContato, $clienteAlheio], $fiscalContato->id, $fiscal->id));
        lanca(InvalidArgumentException::class, static fn () => $servico->definirPrincipal([$fiscalContato, $contratanteAlheio], $fiscalContato->id, $fiscal->id));
        lanca(InvalidArgumentException::class, static fn () => $servico->definirPrincipal([$fiscalContato, $fiscalContato], $fiscalContato->id, $fiscal->id));
    });

    foreach ([
        'encerrado' => ['fimEm' => $troca],
        'futuro' => ['inicioEm' => $fim],
    ] as $situacao => $vigencia) {
        $suite->adicionar("Definir principal recusa alvo {$situacao} no instante informado", static function () use ($contato, $troca, $fiscal, $vigencia): void {
            $alvo = $contato($vigencia);
            $servico = new ServicoContatosCliente();

            lanca(
                InvalidArgumentException::class,
                static fn () => $servico->definirPrincipal([$alvo], $alvo->id, $fiscal->id, $troca),
            );
        });
    }

    $suite->adicionar('Definir principal preserva os indicadores de contatos encerrados e futuros', static function () use ($uuid, $contato, $associar, $troca, $fim, $fiscal): void {
        $encerrado = $contato(['fimEm' => $troca]);
        $principalAtual = $contato(['id' => $uuid(4)]);
        $novoPrincipal = $contato([
            'id' => $uuid(5),
            'inicioEm' => $troca,
            'tipos' => [$associar($fiscal)],
        ]);
        $futuro = $contato(['id' => $uuid(6), 'inicioEm' => $fim]);
        $servico = new ServicoContatosCliente();

        $resultado = $servico->definirPrincipal(
            [$encerrado, $principalAtual, $novoPrincipal, $futuro],
            $novoPrincipal->id,
            $fiscal->id,
            $troca,
        );

        igual(
            [true, false, true, true],
            array_map(static fn (ContatoCliente $registro): bool => $registro->tipos[0]['principal'], $resultado),
        );
    });

    $suite->adicionar('REG-CLI-029: correção mantém identidade, vigência e associações', static function () use ($contato, $fim, $fiscal, $email): void {
        $original = $contato(['fimEm' => $fim]);
        $corrigido = (new ServicoContatosCliente())->corrigir($original, ['meio' => 'telefone', 'valor' => '+5585999999999']);

        igual($original->id, $corrigido->id);
        igual($original->contratanteId, $corrigido->contratanteId);
        igual($original->clienteId, $corrigido->clienteId);
        igual($original->inicioEm, $corrigido->inicioEm);
        igual($original->fimEm, $corrigido->fimEm);
        igual($original->tipos, $corrigido->tipos);
        igual($original->aplicativos, $corrigido->aplicativos);
        igual('telefone', $corrigido->meio);
        igual('+5585999999999', $corrigido->valor);
        igual(true, $corrigido->possuiTipo($fiscal->id));
        igual(true, $corrigido->possuiAplicativo($email->id));
        igual('email', $original->meio);
    });

    $suite->adicionar('Correção recusa identidade, período e campos desconhecidos', static function () use ($uuid, $contato, $troca): void {
        $servico = new ServicoContatosCliente();
        foreach ([
            ['id' => $uuid(90)],
            ['contratanteId' => $uuid(90)],
            ['clienteId' => $uuid(90)],
            ['inicioEm' => $troca],
            ['fimEm' => $troca],
            ['desconhecido' => true],
            ['valor' => '  '],
        ] as $mudancas) {
            lanca(InvalidArgumentException::class, static fn () => $servico->corrigir($contato(), $mudancas));
        }
    });

    $suite->adicionar('REG-CLI-029: substituição encerra vigência e abre um novo contato', static function () use ($uuid, $contato, $troca, $fim): void {
        $novo = $contato(['id' => $uuid(4), 'valor' => 'novo@cliente.test', 'inicioEm' => $troca]);
        foreach ([null, $fim, $troca] as $fimAnterior) {
            $anterior = $contato(['fimEm' => $fimAnterior]);
            [$encerrado, $sucessor] = (new ServicoContatosCliente())->substituir($anterior, $novo);
            igual($troca, $encerrado->fimEm);
            igual($anterior->id, $encerrado->id);
            igual($novo, $sucessor);
            igual($fimAnterior, $anterior->fimEm);
        }
    });

    $suite->adicionar('Substituição exige continuidade, ordem, novo ID e o mesmo titular', static function () use ($uuid, $contato, $inicio, $troca, $fim): void {
        $anterior = $contato(['fimEm' => $troca]);
        $baseNovo = ['id' => $uuid(4), 'inicioEm' => $troca];
        foreach ([
            ['inicioEm' => $fim],
            ['inicioEm' => $inicio],
            ['id' => strtoupper($uuid(1))],
            ['clienteId' => $uuid(90)],
            ['contratanteId' => $uuid(91), 'tipos' => [], 'aplicativos' => []],
        ] as $mudancas) {
            $novo = $contato(array_replace($baseNovo, $mudancas));
            lanca(InvalidArgumentException::class, static fn () => (new ServicoContatosCliente())->substituir($anterior, $novo));
            igual($troca, $anterior->fimEm);
        }
    });

    $suite->adicionar('Contato principal sem data respeita a promoção futura de um contato já vigente', static function () use ($contato, $uuid, $fiscal, $associar): void {
        $agora = new DateTimeImmutable();
        $inicio = $agora->modify('-1 year');
        $troca = $agora->modify('+1 year');
        $a = $contato(['inicioEm' => $inicio]);
        $b = $contato(['id' => $uuid(4), 'inicioEm' => $inicio, 'tipos' => [$associar($fiscal)]]);
        [$a, $b] = (new ServicoContatosCliente())->definirPrincipal([$a, $b], $b->id, $fiscal->id, $troca);

        $antes = $troca->modify('-1 microsecond');
        igual([true, false], [$a->ehPrincipal($fiscal->id, $antes), $b->ehPrincipal($fiscal->id, $antes)]);
        igual([false, true], [$a->ehPrincipal($fiscal->id, $troca), $b->ehPrincipal($fiscal->id, $troca)]);
        igual([true, false], [$a->ehPrincipal($fiscal->id), $b->ehPrincipal($fiscal->id)], 'A deve continuar principal até a promoção de B.');
    });
};
