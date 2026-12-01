<?php

declare(strict_types=1);

use Portal\Comercial\Cliente\Dominio\AplicativoComunicacao;
use Portal\Comercial\Cliente\Dominio\Cliente;
use Portal\Comercial\Cliente\Dominio\ClienteUnidade;
use Portal\Comercial\Cliente\Dominio\ContatoCliente;
use Portal\Comercial\Cliente\Dominio\DocumentoCliente;
use Portal\Comercial\Cliente\Dominio\EnderecoCliente;
use Portal\Comercial\Cliente\Dominio\FiltroClientes;
use Portal\Comercial\Cliente\Dominio\SituacaoCliente;
use Portal\Comercial\Cliente\Dominio\ServicoContatosCliente;
use Portal\Comercial\Cliente\Dominio\TipoContato;
use Portal\Comercial\Cliente\Dominio\TipoDocumento;
use Portal\Comercial\Cliente\Infraestrutura\RepositorioClientesPdo;
use Portal\Core\Confiabilidade\ConflitoVersao;

require_once __DIR__ . '/apoio_persistencia_cliente.php';

return static function (SuiteCore $suite): void {
    $suite->adicionar('Repositório persiste e reconstitui o agregado completo com versão otimista', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            $ativa = SituacaoCliente::criar($ids['situacao_ativa'], 'ativo', 'ativo');
            $bloqueada = SituacaoCliente::criar($ids['situacao_bloqueada'], 'bloqueado', 'bloqueado');
            $clienteId = uuidPersistenciaCliente($banco);
            $cliente = Cliente::criar(
                $clienteId,
                $ids['contratante'],
                $ids['unidade'],
                'Mercantil Alfa',
                'Mercantil Alfa Ltda',
                $ativa,
            );
            $cliente->alterarCodigoErpPadrao('ERP-100');
            $cliente->habilitarUnidade(ClienteUnidade::habilitar(
                $ids['contratante'],
                $clienteId,
                $ids['outra_unidade'],
                'ERP-FILIAL',
                $bloqueada,
            ));

            $tipoDocumento = TipoDocumento::criar(
                $ids['tipo_documento'],
                $ids['contratante'],
                'cnpj',
                'CNPJ',
                '##.###.###/####-##',
            );
            $cliente->adicionarDocumento(DocumentoCliente::criar(
                uuidPersistenciaCliente($banco),
                $ids['contratante'],
                $clienteId,
                $tipoDocumento,
                '12.345.678/0001-90',
                new DateTimeImmutable('2026-01-01T00:00:00Z'),
                null,
                'portal',
            ));
            $cliente->adicionarEndereco(new EnderecoCliente(
                id: uuidPersistenciaCliente($banco),
                contratanteId: $ids['contratante'],
                clienteId: $clienteId,
                paisId: $ids['pais'],
                estadoId: null,
                cidadeId: null,
                bairroId: null,
                cep: '60000-000',
                logradouro: 'Rua Um',
                numero: '100',
                complemento: null,
                semNumero: false,
                cepGenerico: true,
                latitude: -3.73,
                longitude: -38.52,
                inicioEm: new DateTimeImmutable('2026-01-01T00:00:00Z'),
                fimEm: null,
                origem: 'portal',
            ));
            $tipoContato = new TipoContato($ids['tipo_contato'], $ids['contratante'], 'fiscal', 'Fiscal', true);
            $aplicativo = new AplicativoComunicacao($ids['aplicativo'], $ids['contratante'], 'email', 'E-mail', true);
            $cliente->adicionarContato(new ContatoCliente(
                id: uuidPersistenciaCliente($banco),
                contratanteId: $ids['contratante'],
                clienteId: $clienteId,
                meio: 'email',
                valor: 'fiscal@alfa.test',
                inicioEm: new DateTimeImmutable('2026-01-01T00:00:00Z'),
                fimEm: null,
                origem: 'portal',
                tipos: [['tipo' => $tipoContato, 'principal' => true]],
                aplicativos: [$aplicativo],
            ));

            $repositorio = new RepositorioClientesPdo($banco);
            igual(0, $cliente->versao());
            $repositorio->salvar($cliente);
            igual(1, $cliente->versao());

            $obtido = $repositorio->obter($ids['contratante'], $clienteId);
            igual('Mercantil Alfa', $obtido->nomeAbreviado());
            igual('Mercantil Alfa Ltda', $obtido->razaoSocial());
            igual('ERP-100', $obtido->codigoErpPadrao());
            igual('ERP-FILIAL', $obtido->codigoErpNaUnidade($ids['outra_unidade']));
            igual('bloqueado', $obtido->situacaoNaUnidade($ids['outra_unidade'])->comportamento());
            igual(2, count($obtido->unidades()));
            igual(1, count($obtido->documentos()));
            igual('12345678000190', $obtido->documentos()[0]->valorPuro());
            igual(1, count($obtido->enderecos()));
            igual('Rua Um', $obtido->enderecos()[0]->logradouro);
            igual(1, count($obtido->contatos()));
            igual(true, $obtido->contatos()[0]->ehPrincipal($ids['tipo_contato']));
            igual(true, $obtido->contatos()[0]->possuiAplicativo($ids['aplicativo']));
            igual(1, $obtido->versao());

            $obsoleto = $repositorio->obter($ids['contratante'], $clienteId);
            $obtido->completarDados('Alfa Atualizada', 'Mercantil Alfa Atualizada Ltda');
            $repositorio->salvar($obtido);
            igual(2, $obtido->versao());
            igual('Alfa Atualizada', $repositorio->obter($ids['contratante'], $clienteId)->nomeAbreviado());

            $obsoleto->alterarCodigoErpPadrao('OBSOLETO');
            lanca(ConflitoVersao::class, static fn () => $repositorio->salvar($obsoleto));
            igual(1, $obsoleto->versao());
            igual('ERP-100', $repositorio->obter($ids['contratante'], $clienteId)->codigoErpPadrao());
        });
    });

    $suite->adicionar('Repositório isola contratantes, busca de forma estável e deixa o banco reforçar a unidade', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $a = prepararPersistenciaCliente($banco, 'A');
            $b = prepararPersistenciaCliente($banco, 'B');
            $repositorio = new RepositorioClientesPdo($banco);
            $ativaA = SituacaoCliente::criar($a['situacao_ativa'], 'ativo', 'ativo');
            $ativaB = SituacaoCliente::criar($b['situacao_ativa'], 'ativo', 'ativo');
            $clienteAId = uuidPersistenciaCliente($banco);
            $clienteBId = uuidPersistenciaCliente($banco);
            $clienteA = Cliente::criar($clienteAId, $a['contratante'], $a['unidade'], 'Alfa', 'Alfa Ltda', $ativaA);
            $clienteB = Cliente::criar($clienteBId, $b['contratante'], $b['unidade'], 'Beta', 'Beta Ltda', $ativaB);
            $repositorio->salvar($clienteA);
            $repositorio->salvar($clienteB);

            $resultado = $repositorio->buscar(new FiltroClientes($a['contratante'], 'alf', limite: 10));
            igual(1, count($resultado));
            igual($clienteAId, $resultado[0]->id());
            igual([], $repositorio->buscar(new FiltroClientes($a['contratante'], 'beta', limite: 10)));
            lanca(RuntimeException::class, static fn () => $repositorio->obter($b['contratante'], $clienteAId));

            $invalido = $repositorio->obter($a['contratante'], $clienteAId);
            $invalido->habilitarUnidade(ClienteUnidade::habilitar(
                $a['contratante'],
                $clienteAId,
                $b['unidade'],
            ));
            lanca(PDOException::class, static fn () => $repositorio->salvar($invalido));
            igual(1, $repositorio->obter($a['contratante'], $clienteAId)->versao());
            igual(false, $repositorio->obter($a['contratante'], $clienteAId)->habilitadoNaUnidade($b['unidade']));
        });
    });

    $suite->adicionar('Repositório reverte todo o agregado quando um filho viola integridade', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            $clienteId = uuidPersistenciaCliente($banco);
            $cliente = Cliente::criar(
                $clienteId,
                $ids['contratante'],
                $ids['unidade'],
                'Falha',
                'Falha Ltda',
                SituacaoCliente::criar($ids['situacao_ativa'], 'ativo', 'ativo'),
            );
            $tipoInexistente = TipoDocumento::criar(
                uuidPersistenciaCliente($banco),
                $ids['contratante'],
                'inexistente',
                'Inexistente',
            );
            $cliente->adicionarDocumento(DocumentoCliente::criar(
                uuidPersistenciaCliente($banco),
                $ids['contratante'],
                $clienteId,
                $tipoInexistente,
                '123',
                new DateTimeImmutable('2026-01-01T00:00:00Z'),
                null,
                'teste',
            ));
            $repositorio = new RepositorioClientesPdo($banco);

            lanca(PDOException::class, static fn () => $repositorio->salvar($cliente));
            igual(0, $cliente->versao());
            lanca(RuntimeException::class, static fn () => $repositorio->obter($ids['contratante'], $clienteId));
            igual(0, $banco->query("SELECT count(*) FROM cliente WHERE id = '{$clienteId}'")->fetchColumn());
        });
    });

    $suite->adicionar('Repositório troca o contato principal sem violar a unicidade transitória', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            $clienteId = uuidPersistenciaCliente($banco);
            $cliente = Cliente::criar(
                $clienteId,
                $ids['contratante'],
                $ids['unidade'],
                'Principal',
                'Principal Ltda',
                SituacaoCliente::criar($ids['situacao_ativa'], 'ativo', 'ativo'),
            );
            $tipo = new TipoContato($ids['tipo_contato'], $ids['contratante'], 'fiscal', 'Fiscal', true);
            $aplicativo = new AplicativoComunicacao($ids['aplicativo'], $ids['contratante'], 'email', 'E-mail', true);
            $inicio = new DateTimeImmutable('2026-01-01T00:00:00Z');
            $novoPrincipalId = '11111111-1111-4111-8111-111111111111';
            $antigoPrincipalId = 'ffffffff-ffff-4fff-8fff-ffffffffffff';
            $cliente->adicionarContato(new ContatoCliente(
                $novoPrincipalId,
                $ids['contratante'],
                $clienteId,
                'email',
                'novo@cliente.test',
                $inicio,
                null,
                'portal',
                [['tipo' => $tipo, 'principal' => false]],
                [$aplicativo],
            ));
            $cliente->adicionarContato(new ContatoCliente(
                $antigoPrincipalId,
                $ids['contratante'],
                $clienteId,
                'email',
                'antigo@cliente.test',
                $inicio,
                null,
                'portal',
                [['tipo' => $tipo, 'principal' => true]],
                [$aplicativo],
            ));
            $repositorio = new RepositorioClientesPdo($banco);
            $repositorio->salvar($cliente);

            $carregado = $repositorio->obter($ids['contratante'], $clienteId);
            $atualizados = (new ServicoContatosCliente())->definirPrincipal(
                $carregado->contatos(),
                $novoPrincipalId,
                $ids['tipo_contato'],
            );
            foreach ($atualizados as $contato) {
                $carregado->atualizarContato($contato);
            }
            $repositorio->salvar($carregado);

            $persistido = $repositorio->obter($ids['contratante'], $clienteId);
            $porId = [];
            foreach ($persistido->contatos() as $contato) {
                $porId[$contato->id] = $contato;
            }
            igual(true, $porId[$novoPrincipalId]->ehPrincipal($ids['tipo_contato']));
            igual(false, $porId[$antigoPrincipalId]->ehPrincipal($ids['tipo_contato']));
        });
    });

};
