<?php

declare(strict_types=1);

use Portal\Comercial\Cliente\Aplicacao\ComandoCriarCliente;
use Portal\Comercial\Cliente\Aplicacao\ServicoClientes;
use Portal\Comercial\Cliente\Dominio\AplicativoComunicacao;
use Portal\Comercial\Cliente\Dominio\CatalogoEmUso;
use Portal\Comercial\Cliente\Dominio\ClienteUnidade;
use Portal\Comercial\Cliente\Dominio\ServicoContatosCliente;
use Portal\Comercial\Cliente\Dominio\ContatoCliente;
use Portal\Comercial\Cliente\Dominio\DocumentoCliente;
use Portal\Comercial\Cliente\Dominio\FiltroClientes;
use Portal\Comercial\Cliente\Dominio\TipoDocumento;
use Portal\Comercial\Cliente\Dominio\SituacaoCliente;
use Portal\Comercial\Cliente\Dominio\TipoContato;
use Portal\Comercial\Cliente\Infraestrutura\RepositorioClientesPdo;
use Portal\Core\Confiabilidade\ConflitoVersao;
use Portal\Core\Confiabilidade\MetadadosOperacao;
use Portal\Core\Confiabilidade\RegistradorAuditoriaPdo;
use Portal\Core\Seguranca\AcessoNegado;
use Portal\Core\Seguranca\Autorizador;
use Portal\Core\Seguranca\ContextoAcesso;
use Portal\Core\Seguranca\Permissao;

require_once __DIR__ . '/apoio_persistencia_cliente.php';

return static function (SuiteCore $suite): void {
    $suite->adicionar('Serviço cria, altera e audita o agregado na mesma transação', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            $repositorio = new RepositorioClientesPdo($banco);
            $servico = new ServicoClientes(
                $banco,
                $repositorio,
                new Autorizador(),
                new RegistradorAuditoriaPdo($banco),
            );
            $contexto = new ContextoAcesso(
                $ids['usuario'],
                $ids['contratante'],
                [$ids['unidade']],
                [
                    new Permissao('cliente', 'criar', $ids['unidade']),
                    new Permissao('cliente', 'alterar', $ids['unidade']),
                    new Permissao('cliente', 'consultar', $ids['unidade']),
                ],
                1,
            );
            $clienteId = uuidPersistenciaCliente($banco);
            $correlacao = uuidPersistenciaCliente($banco);
            $metadados = new MetadadosOperacao(
                programa: 'administracao-clientes',
                correlacao: $correlacao,
                origem: 'portal',
                ip: '2001:db8::1',
                sistemaOperacional: 'Windows 11',
                equipamento: 'NOTEBOOK-TESTE',
            );
            $comando = new ComandoCriarCliente(
                id: $clienteId,
                contratanteId: $ids['contratante'],
                unidadeOrigemId: $ids['unidade'],
                nomeAbreviado: 'Cliente Auditável',
                razaoSocial: 'Cliente Auditável Ltda',
                situacaoInicial: SituacaoCliente::criar($ids['situacao_ativa'], 'ativo', 'ativo'),
            );

            $criado = $servico->criar($contexto, $comando, $metadados);
            igual(1, $criado->versao());
            $auditoria = $banco->query("SELECT * FROM auditoria_alteracao WHERE registro_id = '{$clienteId}'")->fetch(PDO::FETCH_ASSOC);
            verdadeiro(is_array($auditoria));
            igual('cliente', $auditoria['tipo']);
            igual('0', (string) $auditoria['versao_anterior']);
            igual('1', (string) $auditoria['versao_nova']);
            igual([], json_decode((string) $auditoria['antes'], true, 512, JSON_THROW_ON_ERROR));
            igual('Cliente Auditável', json_decode((string) $auditoria['depois'], true, 512, JSON_THROW_ON_ERROR)['nomeAbreviado']);
            igual($ids['usuario'], $auditoria['usuario_id']);
            igual('administracao-clientes', $auditoria['programa']);
            igual($correlacao, $auditoria['correlacao']);
            igual('portal', $auditoria['origem']);
            igual('2001:db8::1', $auditoria['ip']);
            igual('Windows 11', $auditoria['sistema_operacional']);
            igual('NOTEBOOK-TESTE', $auditoria['equipamento']);

            $alterado = $servico->alterar(
                $contexto,
                $clienteId,
                $ids['unidade'],
                1,
                ['codigoErpPadrao' => 'ERP-200'],
                $metadados,
            );
            igual(2, $alterado->versao());
            igual('ERP-200', $alterado->codigoErpPadrao());

            $tipo = new TipoContato($ids['tipo_contato'], $ids['contratante'], 'fiscal', 'Fiscal', true);
            $aplicativo = new AplicativoComunicacao($ids['aplicativo'], $ids['contratante'], 'email', 'E-mail', true);
            $contato = new ContatoCliente(
                id: uuidPersistenciaCliente($banco),
                contratanteId: $ids['contratante'],
                clienteId: $clienteId,
                meio: 'email',
                valor: 'nfe@cliente.test',
                inicioEm: new DateTimeImmutable('2026-01-01T00:00:00Z'),
                fimEm: null,
                origem: 'portal',
                tipos: [['tipo' => $tipo, 'principal' => true]],
                aplicativos: [$aplicativo],
            );
            $comContato = $servico->adicionarContato(
                $contexto,
                $clienteId,
                $ids['unidade'],
                2,
                $contato,
                $metadados,
            );
            igual(3, $comContato->versao());
            igual(1, count($repositorio->obter($ids['contratante'], $clienteId)->contatos()));
            igual(3, $banco->query("SELECT count(*) FROM auditoria_alteracao WHERE registro_id = '{$clienteId}'")->fetchColumn());
            igual($clienteId, $servico->consultar($contexto, $clienteId, $ids['unidade'])->id());
        });
    });

    $suite->adicionar('Serviço nega operação, contratante e unidade fora do contexto sem gravar dados', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco, 'A');
            $outro = prepararPersistenciaCliente($banco, 'B');
            $servico = new ServicoClientes(
                $banco,
                new RepositorioClientesPdo($banco),
                new Autorizador(),
                new RegistradorAuditoriaPdo($banco),
            );
            $situacao = SituacaoCliente::criar($ids['situacao_ativa'], 'ativo', 'ativo');
            $metadados = new MetadadosOperacao('administracao-clientes', uuidPersistenciaCliente($banco), 'portal');
            $contextoSemPermissao = new ContextoAcesso(
                $ids['usuario'],
                $ids['contratante'],
                [$ids['unidade']],
                [],
                1,
            );
            $contextoOutroContratante = new ContextoAcesso(
                $outro['usuario'],
                $outro['contratante'],
                [$outro['unidade']],
                [new Permissao('cliente', 'criar', $outro['unidade'])],
                1,
            );
            $semPermissaoId = uuidPersistenciaCliente($banco);
            $outroContratanteId = uuidPersistenciaCliente($banco);

            lanca(AcessoNegado::class, static fn () => $servico->criar(
                $contextoSemPermissao,
                new ComandoCriarCliente($semPermissaoId, $ids['contratante'], $ids['unidade'], 'Negado', 'Negado Ltda', $situacao),
                $metadados,
            ));
            lanca(AcessoNegado::class, static fn () => $servico->criar(
                $contextoOutroContratante,
                new ComandoCriarCliente($outroContratanteId, $ids['contratante'], $ids['unidade'], 'Cruzado', 'Cruzado Ltda', $situacao),
                $metadados,
            ));
            lanca(AcessoNegado::class, static fn () => $servico->criar(
                new ContextoAcesso(
                    $ids['usuario'],
                    $ids['contratante'],
                    [$ids['unidade']],
                    [new Permissao('cliente', 'criar', $ids['unidade'])],
                    1,
                ),
                new ComandoCriarCliente(uuidPersistenciaCliente($banco), $ids['contratante'], $ids['outra_unidade'], 'Unidade', 'Unidade Ltda', $situacao),
                $metadados,
            ));

            igual(0, $banco->query(
                "SELECT count(*) FROM cliente WHERE id IN ('{$semPermissaoId}', '{$outroContratanteId}')",
            )->fetchColumn());
        });
    });

    $suite->adicionar('Falha de auditoria reverte a criação e conflito de versão não gera histórico', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            $repositorio = new RepositorioClientesPdo($banco);
            $servico = new ServicoClientes(
                $banco,
                $repositorio,
                new Autorizador(),
                new RegistradorAuditoriaPdo($banco),
            );
            $permissoes = [
                new Permissao('cliente', 'criar', $ids['unidade']),
                new Permissao('cliente', 'alterar', $ids['unidade']),
            ];
            $usuarioInexistente = uuidPersistenciaCliente($banco);
            $contextoInvalido = new ContextoAcesso(
                $usuarioInexistente,
                $ids['contratante'],
                [$ids['unidade']],
                $permissoes,
                1,
            );
            $metadados = new MetadadosOperacao('administracao-clientes', uuidPersistenciaCliente($banco), 'portal');
            $clienteId = uuidPersistenciaCliente($banco);
            $comando = new ComandoCriarCliente(
                $clienteId,
                $ids['contratante'],
                $ids['unidade'],
                'Rollback',
                'Rollback Ltda',
                SituacaoCliente::criar($ids['situacao_ativa'], 'ativo', 'ativo'),
            );

            lanca(PDOException::class, static fn () => $servico->criar($contextoInvalido, $comando, $metadados));
            igual(0, $banco->query("SELECT count(*) FROM cliente WHERE id = '{$clienteId}'")->fetchColumn());

            $contexto = new ContextoAcesso($ids['usuario'], $ids['contratante'], [$ids['unidade']], $permissoes, 1);
            $criado = $servico->criar($contexto, $comando, $metadados);
            igual(1, $criado->versao());
            lanca(ConflitoVersao::class, static fn () => $servico->alterar(
                $contexto,
                $clienteId,
                $ids['unidade'],
                0,
                ['codigoErpPadrao' => 'NÃO GRAVAR'],
                $metadados,
            ));
            igual(1, $repositorio->obter($ids['contratante'], $clienteId)->versao());
            igual(1, $banco->query("SELECT count(*) FROM auditoria_alteracao WHERE registro_id = '{$clienteId}'")->fetchColumn());
        });
    });

    $suite->adicionar('Edição cadastral e mudança de situação possuem perfis independentes', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            [$servico, $id, $meta] = cenarioServicoCliente($banco, $ids);
            $editor = perfilPersistenciaCliente($ids, ['alterar']);
            $gestor = perfilPersistenciaCliente($ids, ['alterar_situacao']);
            $bloqueio = SituacaoCliente::criar($ids['situacao_bloqueada'], 'bloqueado', 'bloqueado');
            $unidade = $ids['unidade'];
            // O contrato de edição comum aceita somente dados cadastrais.
            $editar = new ReflectionMethod(ServicoClientes::class, 'alterar');
            igual('array', (string) $editar->getParameters()[4]->getType());
            lanca(InvalidArgumentException::class, fn () => $servico->alterar($editor, $id, $unidade, 1, ['situacao' => $bloqueio], $meta));
            lanca(AcessoNegado::class, fn () => $servico->alterarSituacao($editor, $id, $unidade, 1, $bloqueio, $meta));
            lanca(AcessoNegado::class, fn () => $servico->alterar($gestor, $id, $unidade, 1, ['nomeAbreviado' => 'Mudança'], $meta));
            $antes = (new RepositorioClientesPdo($banco))->obter($ids['contratante'], $id);
            igual(1, $antes->versao());
            igual('ativo', $antes->situacao()->comportamento());
            igual(1, count(historicoPersistenciaCliente($banco, $id)));
            igual(2, $servico->alterarSituacao($gestor, $id, $unidade, 1, $bloqueio, $meta)->versao());
            $historico = historicoPersistenciaCliente($banco, $id);
            igual('ativo', $historico[1]['antes']['situacao']['comportamento']);
            igual('bloqueado', $historico[1]['depois']['situacao']['comportamento']);
        });
    });

    $suite->adicionar('Somente o perfil da filial de destino habilita a filial', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            [$servico, $id, $meta] = cenarioServicoCliente($banco, $ids);
            $vinculo = ClienteUnidade::habilitar($ids['contratante'], $id, $ids['outra_unidade']);
            $habilitar = fn ($perfil) => $servico->habilitarUnidade(contexto: $perfil, clienteId: $id,
                versaoEsperada: 1, vinculo: $vinculo, metadados: $meta);
            lanca(AcessoNegado::class, fn () => $habilitar(perfilPersistenciaCliente($ids, ['alterar'])));
            $antes = (new RepositorioClientesPdo($banco))->obter($ids['contratante'], $id);
            igual(false, $antes->habilitadoNaUnidade($ids['outra_unidade']));
            igual(1, $antes->versao());
            igual(1, count(historicoPersistenciaCliente($banco, $id)));
            igual(true, $habilitar(perfilPersistenciaCliente($ids, ['alterar'], $ids['outra_unidade']))
                ->habilitadoNaUnidade($ids['outra_unidade']));
        });
    });

    $suite->adicionar('Recursos fora do contratante e ausentes têm a mesma resposta do serviço', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $a = prepararPersistenciaCliente($banco);
            $b = prepararPersistenciaCliente($banco, 'B');
            [$servico, $id, $meta] = cenarioServicoCliente($banco, $a);
            [, $outro] = cenarioServicoCliente($banco, $b);
            $perfil = perfilPersistenciaCliente($a, ['alterar', 'consultar']);
            foreach ([$outro, uuidPersistenciaCliente($banco)] as $fora) {
                $consulta = lanca(AcessoNegado::class, fn () => $servico->consultar($perfil, $fora, $a['unidade']));
                $edicao = lanca(AcessoNegado::class, fn () => $servico->alterar($perfil, $fora, $a['unidade'], 1, ['nomeAbreviado' => 'Nome'], $meta));
                igual('Operação não autorizada.', $consulta->getMessage());
                igual($consulta->getMessage(), $edicao->getMessage());
            }
            $vinculo = ClienteUnidade::habilitar($b['contratante'], $outro, $a['unidade']);
            $erro = lanca(AcessoNegado::class, fn () => $servico->habilitarUnidade(contexto: $perfil,
                clienteId: $id, versaoEsperada: 1, vinculo: $vinculo, metadados: $meta));
            igual('Operação não autorizada.', $erro->getMessage());
            foreach ([[$a, $id], [$b, $outro]] as [$ids, $registro]) {
                $obtido = (new RepositorioClientesPdo($banco))->obter($ids['contratante'], $registro);
                igual(1, $obtido->versao());
                igual(1, count($obtido->unidades()));
                igual(1, count(historicoPersistenciaCliente($banco, $registro)));
            }
        });
    });

    $suite->adicionar('Montagem PDO exige a mesma conexão para dados e auditoria', static function (): void {
        $a = conectarBancoPersistenciaCliente();
        $b = conectarBancoPersistenciaCliente();
        foreach ([[$a, $b], [$b, $a]] as [$dados, $auditoria]) {
            lanca(InvalidArgumentException::class, fn () => new ServicoClientes(
                $a, new RepositorioClientesPdo($dados), new Autorizador(), new RegistradorAuditoriaPdo($auditoria),
            ));
        }
    });

    $suite->adicionar('Segunda conexão vê o rollback integral quando a auditoria da edição falha', static function (): void {
        testarClienteEmDuasConexoes(static function (PDO $banco, PDO $observador, array $ids): void {
            [$servico, $id, $meta] = cenarioServicoCliente($banco, $ids);
            $idsIncorretos = array_replace($ids, ['usuario' => uuidPersistenciaCliente($banco)]);
            $perfil = perfilPersistenciaCliente($idsIncorretos, ['alterar']);
            igual(false, $banco->inTransaction());
            lanca(PDOException::class, fn () => $servico->alterar($perfil, $id, $ids['unidade'], 1, ['codigoErpPadrao' => 'ERP'], $meta));
            $obtido = (new RepositorioClientesPdo($observador))->obter($ids['contratante'], $id);
            igual(1, $obtido->versao());
            igual(null, $obtido->codigoErpPadrao());
            igual(1, count(historicoPersistenciaCliente($observador, $id)));
        });
    });

    foreach (['Documento', 'Endereco', 'Contato'] as $filho) {
        $suite->adicionar("{$filho} mantém identidade na correção e abre novo período na substituição", static function () use ($filho): void {
            testarPersistenciaCliente(static function (PDO $banco) use ($filho): void {
                $ids = prepararPersistenciaCliente($banco);
                [$servico, $id, $meta] = cenarioServicoCliente($banco, $ids);
                $perfil = perfilPersistenciaCliente($ids, ['alterar']);
                $inicio = new DateTimeImmutable('2026-01-10T12:00:00-03:00');
                $troca = $inicio->modify('+1 day');
                $original = uuidPersistenciaCliente($banco);
                $novo = uuidPersistenciaCliente($banco);
                $tipo = TipoDocumento::criar($ids['tipo_documento'], $ids['contratante'], 'cnpj', 'CNPJ');
                $registro = fn ($chave, $momento, $valor) => match ($filho) {
                    'Documento' => DocumentoCliente::criar($chave, $ids['contratante'], $id, $tipo, $valor, $momento, null, 'portal'),
                    'Endereco' => enderecoPersistenciaCliente($ids, $id, $chave, $momento, $valor),
                    'Contato' => new ContatoCliente($chave, $ids['contratante'], $id, 'telefone', $valor, $momento, null, 'portal'),
                };
                $campo = $filho === 'Endereco' ? 'logradouro' : 'valor';
                $colecao = strtolower($filho) . 's';
                $correcao = $filho === 'Documento' ? '222' : [$campo => '222'];
                $servico->{'adicionar' . $filho}($perfil, $id, $ids['unidade'], 1, $registro($original, $inicio, '111'), $meta);
                $corrigir = fn ($versao) => $servico->{'corrigir' . $filho}($perfil, $id, $ids['unidade'], $versao, $original, $correcao, $meta);
                $substituir = fn ($versao) => $servico->{'substituir' . $filho}($perfil, $id, $ids['unidade'], $versao, $original, $registro($novo, $troca, '333'), $meta);
                lanca(ConflitoVersao::class, fn () => $corrigir(1));
                igual(3, $corrigir(2)->versao());
                lanca(ConflitoVersao::class, fn () => $substituir(2));
                igual(4, $substituir(3)->versao());
                $hist = historicoPersistenciaCliente($banco, $id);
                igual(4, count($hist));
                $antes = $hist[2]['antes'][$colecao][0];
                $depois = $hist[2]['depois'][$colecao][0];
                igual([$original, '111'], [$antes['id'], $antes[$campo]]);
                igual([$original, '222', $antes['inicioEm'], null], [$depois['id'], $depois[$campo], $depois['inicioEm'], $depois['fimEm']]);
                $par = array_column($hist[3]['depois'][$colecao], null, 'id');
                igual('222', $hist[3]['antes'][$colecao][0][$campo]);
                igual('333', $par[$novo][$campo]);
                igual($troca->format('U.u'), (new DateTimeImmutable($par[$original]['fimEm']))->format('U.u'));
                igual($par[$original]['fimEm'], $par[$novo]['inicioEm']);
                $gravado = (new RepositorioClientesPdo($banco))->obter($ids['contratante'], $id)->{$colecao}();
                igual(2, count($gravado));
                $fim = $filho === 'Documento' ? $gravado[0]->fimEm() : $gravado[0]->fimEm;
                igual($troca->format('U.u'), $fim->format('U.u'));
            });
        });
    }

    $suite->adicionar('Pesquisa, histórico e manutenção de catálogo usam permissões específicas por unidade', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            [$servico, $id, $meta] = cenarioServicoCliente($banco, $ids);
            $unidade = $ids['unidade'];
            $filtro = new FiltroClientes($ids['contratante'], 'Matriz');
            $consultar = perfilPersistenciaCliente($ids, ['consultar']);
            $historico = perfilPersistenciaCliente($ids, ['consultar_historico']);
            $manter = perfilPersistenciaCliente($ids, ['manter_catalogo']);
            $buscar = fn ($p, $u) => $servico->buscar($p, $filtro, $u);
            $listar = fn ($p, $u) => $servico->consultarHistorico($p, $id, $u);
            $salvar = fn ($p, $u) => $servico->manterCatalogo($p, $u, 'tipos-contato', $ids['tipo_contato'], ['nome' => 'Cobrança', 'ativo' => false], $meta, versaoEsperada: 0);
            foreach ([[$buscar, $historico, $consultar], [$listar, $manter, $historico], [$salvar, $consultar, $manter]] as [$acao, $negado, $permitido]) {
                lanca(AcessoNegado::class, fn () => $acao($negado, $unidade));
                lanca(AcessoNegado::class, fn () => $acao($permitido, $ids['outra_unidade']));
            }
            igual([$id], array_map(fn ($c) => $c->id(), $buscar($consultar, $unidade)));
            igual(1, count($listar($historico, $unidade)));
            igual(0, count(historicoPersistenciaCliente($banco, $ids['tipo_contato'])));
            $salvar($manter, $unidade);
            $auditado = historicoPersistenciaCliente($banco, $ids['tipo_contato']);
            igual(1, count($auditado));
            igual('Fiscal', $auditado[0]['antes']['nome']);
            igual('Cobrança', $auditado[0]['depois']['nome']);
            igual(false, $banco->query("SELECT ativo FROM tipo_contato WHERE id = '{$ids['tipo_contato']}'")->fetchColumn());
        });
    });

    foreach (['Endereco', 'Contato'] as $especie) {
        $suite->adicionar("Substituição futura de {$especie} preserva a preferência até a fronteira", static function () use ($especie): void {
            testarPersistenciaCliente(static function (PDO $banco) use ($especie): void {
                $ids = prepararPersistenciaCliente($banco);
                [$servico, $cliente, $meta] = cenarioServicoCliente($banco, $ids);
                $perfil = perfilPersistenciaCliente($ids, ['alterar', 'consultar']);
                $inicio = new DateTimeImmutable('2080-01-01T08:00:00Z');
                $troca = $inicio->modify('+1 month');
                $antigo = uuidPersistenciaCliente($banco);
                $novo = uuidPersistenciaCliente($banco);
                if ($especie === 'Endereco') {
                    $tipo = uuidPersistenciaCliente($banco);
                    inserirPersistenciaCliente($banco, 'tipo_endereco', [
                        'id' => $tipo, 'contratante_id' => $ids['contratante'], 'codigo' => 'entrega', 'nome' => 'Entrega',
                    ]);
                    $criar = fn ($id, $data) => enderecoPersistenciaCliente($ids, $cliente, $id, $data, 'Rua')
                        ->corrigir(['tipos' => [['tipoId' => $tipo, 'padrao' => true]]]);
                    $campo = 'padrao';
                } else {
                    $tipo = new TipoContato($ids['tipo_contato'], $ids['contratante'], 'fiscal', 'Fiscal', true);
                    $criar = fn ($id, $data) => new ContatoCliente($id, $ids['contratante'], $cliente,
                        'email', 'a@b.test', $data, null, 'portal', [['tipo' => $tipo, 'principal' => true]]);
                    $campo = 'principal';
                }
                $servico->{'adicionar' . $especie}($perfil, $cliente, $ids['unidade'], 1, $criar($antigo, $inicio), $meta);
                $salvo = $servico->{'substituir' . $especie}($perfil, $cliente, $ids['unidade'], 2, $antigo, $criar($novo, $troca), $meta);
                igual(3, $salvo->versao());
                $obtido = $servico->consultar($perfil, $cliente, $ids['unidade']);
                $colecao = strtolower($especie) . 's';
                $registros = $obtido->{$colecao}();
                igual(2, count($registros));
                foreach ([[$troca->modify('-1 microsecond'), $antigo], [$troca, $novo]] as [$momento, $esperado]) {
                    $selecionados = array_filter($registros, fn ($item) => $item->tipos[0][$campo] && $item->inicioEm <= $momento
                        && ($item->fimEm === null || $momento < $item->fimEm));
                    igual([$esperado], array_values(array_column($selecionados, 'id')));
                }
                $auditoria = historicoPersistenciaCliente($banco, $cliente);
                igual(3, count($auditoria));
                $ultima = $auditoria[2];
                igual([2, 3], [(int) $ultima['versao_anterior'], (int) $ultima['versao_nova']]);
                igual([$antigo], array_column($ultima['antes'][$colecao], 'id'));
                $depois = array_column($ultima['depois'][$colecao], null, 'id');
                igual(true, $depois[$antigo]['tipos'][0][$campo]);
                igual(true, $depois[$novo]['tipos'][0][$campo]);
                igual($depois[$antigo]['fimEm'], $depois[$novo]['inicioEm']);

                // Ampliar o titular não estende a preferência histórica.
                $tabela = $especie === 'Endereco' ? 'cliente_endereco' : 'cliente_contato';
                $banco->prepare("UPDATE {$tabela} SET fim_em = NULL WHERE id = ?")->execute([$antigo]);
                $vigente = $servico->consultar($perfil, $cliente, $ids['unidade']);
                $ver = fn ($item) => $especie === 'Endereco' ? $item->ehPadrao($tipo, $troca) : $item->ehPrincipal($tipo->id, $troca);
                igual([$novo], array_values(array_column(array_filter($vigente->{$colecao}(), $ver), 'id')));
            });
        });
    }

    $suite->adicionar('Dois editores da mesma revisão de catálogo geram uma só alteração', static function (): void {
        testarClienteEmDuasConexoes(static function (PDO $a, PDO $b, array $ids): void {
            $perfil = perfilPersistenciaCliente($ids, ['manter_catalogo']);
            $meta = new MetadadosOperacao('cadastro', uuidPersistenciaCliente($a), 'portal');
            $salvar = fn (PDO $pdo, string $nome, int $versao) => servicoPersistenciaCliente($pdo)->manterCatalogo(
                $perfil, $ids['unidade'], 'tipos-contato', $ids['tipo_contato'], ['nome' => $nome], $meta, versaoEsperada: $versao);
            $salvar($a, 'Versão um', 0);
            lanca(ConflitoVersao::class, fn () => $salvar($b, 'Perdida', 0));
            igual('Versão um', $b->query("SELECT nome FROM tipo_contato WHERE id = '{$ids['tipo_contato']}'")->fetchColumn());
            $auditoria = historicoPersistenciaCliente($b, $ids['tipo_contato']);
            igual(1, count($auditoria));
            igual([0, 1], [(int) $auditoria[0]['versao_anterior'], (int) $auditoria[0]['versao_nova']]);
            $salvar($b, 'Versão dois', 1);
            igual(2, count(historicoPersistenciaCliente($a, $ids['tipo_contato'])));
        });
    });

    $suite->adicionar('Transferência de principal atualiza dois contatos em uma versão e uma auditoria', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            [$servico, $cliente, $meta] = cenarioServicoCliente($banco, $ids);
            $perfil = perfilPersistenciaCliente($ids, ['alterar', 'consultar']);
            $tipo = new TipoContato($ids['tipo_contato'], $ids['contratante'], 'fiscal', 'Fiscal', true);
            $a = uuidPersistenciaCliente($banco);
            $b = uuidPersistenciaCliente($banco);
            $inicio = new DateTimeImmutable('2020-01-01T00:00:00Z');
            foreach ([[$a, true, 1], [$b, false, 2]] as [$id, $principal, $versao]) {
                $contato = new ContatoCliente($id, $ids['contratante'], $cliente, 'email', 'a@b.test', $inicio, null,
                    'portal', [['tipo' => $tipo, 'principal' => $principal]]);
                $servico->adicionarContato($perfil, $cliente, $ids['unidade'], $versao, $contato, $meta);
            }
            $trocar = fn ($versao) => $servico->definirContatoPrincipal($perfil, $cliente, $ids['unidade'], $versao, $b, $tipo->id, $meta);
            lanca(ConflitoVersao::class, fn () => $trocar(2));
            igual(4, $trocar(3)->versao());
            $recarregado = $servico->consultar($perfil, $cliente, $ids['unidade']);
            $principais = (new ServicoContatosCliente())->destinatarios($recarregado->contatos(), $tipo->id, true);
            igual([$b], array_column($principais, 'id'));
            $hist = historicoPersistenciaCliente($banco, $cliente);
            igual(4, count($hist));
            foreach (['antes' => $a, 'depois' => $b] as $lado => $id) {
                $principais = array_filter($hist[3][$lado]['contatos'], fn ($c) => $c['tipos'][0]['principal']);
                igual([$id], array_values(array_column($principais, 'id')));
            }
        });
    });

    $suite->adicionar('Máscara alterada preserva valor histórico em hidratação, edição e auditoria', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            [$servico, $cliente, $meta] = cenarioServicoCliente($banco, $ids);
            $perfil = perfilPersistenciaCliente($ids, ['alterar', 'consultar']);
            $tipo = TipoDocumento::criar($ids['tipo_documento'], $ids['contratante'], 'cnpj', 'CNPJ');
            $doc = DocumentoCliente::criar(uuidPersistenciaCliente($banco), $ids['contratante'], $cliente, $tipo,
                '12-34', new DateTimeImmutable('2020-01-01'), null, 'portal');
            $servico->adicionarDocumento($perfil, $cliente, $ids['unidade'], 1, $doc, $meta);
            $banco->prepare('UPDATE tipo_documento SET mascara = ? WHERE id = ?')->execute(['##-##', $tipo->id()]);
            $obtido = $servico->consultar($perfil, $cliente, $ids['unidade'])->documentos()[0];
            igual('##-##', $obtido->tipo()->mascara());
            igual('12-34', $obtido->valorPuro());
            $servico->alterar($perfil, $cliente, $ids['unidade'], 2, ['codigoErpPadrao' => 'E1'], $meta);
            $hist = historicoPersistenciaCliente($banco, $cliente);
            foreach (['antes', 'depois'] as $lado) {
                igual('12-34', $hist[2][$lado]['documentos'][0]['valor']);
            }
            igual('12-34', $banco->query("SELECT valor FROM cliente_documento WHERE id = '{$doc->id()}'")->fetchColumn());
            $servico->corrigirDocumento($perfil, $cliente, $ids['unidade'], 3, $doc->id(), '56-78', $meta);
            igual('5678', $servico->consultar($perfil, $cliente, $ids['unidade'])->documentos()[0]->valorPuro());
        });
    });

    $suite->adicionar('Catálogo distingue localidade própria em uso de referência fora do escopo', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $a = prepararPersistenciaCliente($banco);
            $b = prepararPersistenciaCliente($banco, 'B');
            [$servico, $cliente, $meta] = cenarioServicoCliente($banco, $a);
            $estado = uuidPersistenciaCliente($banco);
            $outroPais = uuidPersistenciaCliente($banco);
            inserirPersistenciaCliente($banco, 'pais', ['id' => $outroPais, 'contratante_id' => $a['contratante'],
                'nome' => 'Argentina', 'nome_normalizado' => 'argentina']);
            inserirPersistenciaCliente($banco, 'estado', ['id' => $estado, 'contratante_id' => $a['contratante'],
                'pais_id' => $a['pais'], 'nome' => 'Ceará', 'nome_normalizado' => 'ceara']);
            $endereco = enderecoPersistenciaCliente($a, $cliente, uuidPersistenciaCliente($banco),
                new DateTimeImmutable('2020-01-01'), 'Rua')->corrigir(['estadoId' => $estado]);
            $servico->adicionarEndereco(perfilPersistenciaCliente($a, ['alterar']), $cliente, $a['unidade'], 1, $endereco, $meta);
            $perfil = perfilPersistenciaCliente($a, ['manter_catalogo']);
            $mover = fn ($pais) => $servico->manterCatalogo($perfil, $a['unidade'], 'estados', $estado,
                ['pais_id' => $pais], $meta, versaoEsperada: 0);
            lanca(CatalogoEmUso::class, fn () => $mover($outroPais));
            lanca(AcessoNegado::class, fn () => $mover($b['pais']));
            igual($a['pais'], $banco->query("SELECT pais_id FROM estado WHERE id = '{$estado}'")->fetchColumn());
            igual([], historicoPersistenciaCliente($banco, $estado));
        });
    });

    foreach (['Endereco', 'Contato'] as $especie) {
        $suite->adicionar("Promoção de {$especie} em março conserva as escolhas de janeiro e fevereiro", static function () use ($especie): void {
            testarPersistenciaCliente(static function (PDO $banco) use ($especie): void {
                $ids = prepararPersistenciaCliente($banco);
                [$servico, $cliente, $meta] = cenarioServicoCliente($banco, $ids);
                $perfil = perfilPersistenciaCliente($ids, ['consultar','alterar']);
                $janeiro = new DateTimeImmutable('2026-01-01T00:00:00.123456Z');
                $fevereiro = new DateTimeImmutable('2026-02-01T00:00:00.123456Z');
                $marco = new DateTimeImmutable('2026-03-01T00:00:00.123456Z');
                $a = uuidPersistenciaCliente($banco);
                $b = uuidPersistenciaCliente($banco);
                $c = uuidPersistenciaCliente($banco);
                if ($especie === 'Endereco') {
                    $tipoId = uuidPersistenciaCliente($banco);
                    inserirPersistenciaCliente($banco, 'tipo_endereco', ['id' => $tipoId, 'contratante_id' => $ids['contratante'], 'codigo' => 'entrega', 'nome' => 'Entrega']);
                    $criar = fn ($id, $inicio, $padrao) => enderecoPersistenciaCliente($ids, $cliente, $id, $inicio, 'Rua')
                        ->corrigir(['tipos' => [['tipoId' => $tipoId, 'padrao' => $padrao]]]);
                    $promover = 'definirEnderecoPadrao';
                    $preferido = fn ($item, $instante) => $item->ehPadrao($tipoId, $instante);
                } else {
                    $tipoId = $ids['tipo_contato'];
                    $tipo = new TipoContato($tipoId, $ids['contratante'], 'fiscal', 'Fiscal', true);
                    $criar = fn ($id, $inicio, $principal) => new ContatoCliente($id, $ids['contratante'], $cliente, 'email',
                        'teste@example.test', $inicio, null, 'teste', [['tipo' => $tipo, 'principal' => $principal]]);
                    $promover = 'definirContatoPrincipal';
                    $preferido = fn ($item, $instante) => $item->ehPrincipal($tipoId, $instante);
                }
                $servico->{'adicionar' . $especie}($perfil, $cliente, $ids['unidade'], 1, $criar($a, $janeiro, true), $meta);
                $servico->{'adicionar' . $especie}($perfil, $cliente, $ids['unidade'], 2, $criar($b, $janeiro, false), $meta);
                $servico->{'substituir' . $especie}($perfil, $cliente, $ids['unidade'], 3, $a, $criar($c, $fevereiro, true), $meta);
                $servico->{$promover}($perfil, $cliente, $ids['unidade'], 4, $b, $tipoId, $meta, momento: $marco);
                $recarregado = $servico->consultar($perfil, $cliente, $ids['unidade']);
                igual(5, $recarregado->versao());
                $colecao = strtolower($especie) . 's';
                $registros = $recarregado->{$colecao}();
                foreach ([[$janeiro, $a], [$fevereiro->modify('-1 microsecond'), $a], [$fevereiro, $c],
                          [$marco->modify('-1 microsecond'), $c], [$marco, $b], [$marco->modify('+1 day'), $b]] as [$instante, $esperado]) {
                    $escolhidos = array_filter($registros, fn ($item) => $preferido($item, $instante));
                    igual([$esperado], array_values(array_column($escolhidos, 'id')));
                }
                $hist = historicoPersistenciaCliente($banco, $cliente);
                igual(5, count($hist));
                igual([4, 5], [(int) $hist[4]['versao_anterior'], (int) $hist[4]['versao_nova']]);
                $limites = static function (array $snapshot, string $id) use ($colecao): array {
                    $registro = array_column($snapshot[$colecao], null, 'id')[$id];
                    return array_map(static fn ($p) => [
                        (new DateTimeImmutable($p['inicioEm']))->format('U.u'),
                        $p['fimEm'] === null ? null : (new DateTimeImmutable($p['fimEm']))->format('U.u'),
                    ], $registro['tipos'][0]['periodosPreferencia']);
                };
                $antes = $hist[4]['antes'];
                $depois = $hist[4]['depois'];
                igual([[$janeiro->format('U.u'), $fevereiro->format('U.u')]], $limites($antes, $a));
                igual($limites($antes, $a), $limites($depois, $a));
                igual([], $limites($antes, $b));
                igual([[$fevereiro->format('U.u'), null]], $limites($antes, $c));
                igual([[$fevereiro->format('U.u'), $marco->format('U.u')]], $limites($depois, $c));
                igual([[$marco->format('U.u'), null]], $limites($depois, $b));

                $tabela = 'cliente_' . strtolower($especie) . '_tipo';
                $coluna = 'cliente_' . strtolower($especie) . '_id';
                $adulterar = fn ($id, $inicio, $fim) => $banco->prepare(
                    "UPDATE {$tabela} SET periodos_preferencia = tstzmultirange(tstzrange(?, ?, '[)')) WHERE {$coluna} = ?",
                )->execute([$inicio->format('Y-m-d\TH:i:s.uP'), $fim?->format('Y-m-d\TH:i:s.uP'), $id]);
                exigirRestricaoMigracaoCliente($banco, '23514', fn () => $adulterar($a, $janeiro->modify('-1 day'), $fevereiro));
                exigirRestricaoMigracaoCliente($banco, '23P01', fn () => $adulterar($b, $fevereiro, null));
                igual(5, count(historicoPersistenciaCliente($banco, $cliente)));
            });
        });
    }
};
