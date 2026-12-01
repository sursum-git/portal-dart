<?php

declare(strict_types=1);

use Portal\Comercial\Cliente\Aplicacao\ComandoCriarCliente;
use Portal\Comercial\Cliente\Aplicacao\ServicoClientes;
use Portal\Comercial\Cliente\Dominio\AplicativoComunicacao;
use Portal\Comercial\Cliente\Dominio\ContatoCliente;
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
                static function ($cliente): void {
                    $cliente->alterarCodigoErpPadrao('ERP-200');
                },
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
                static function ($cliente): void {
                    $cliente->alterarCodigoErpPadrao('NÃO GRAVAR');
                },
                $metadados,
            ));
            igual(1, $repositorio->obter($ids['contratante'], $clienteId)->versao());
            igual(1, $banco->query("SELECT count(*) FROM auditoria_alteracao WHERE registro_id = '{$clienteId}'")->fetchColumn());
        });
    });
};
