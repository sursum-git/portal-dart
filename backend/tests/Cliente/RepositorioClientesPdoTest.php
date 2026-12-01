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


    $suite->adicionar('Tipos de endereço, troca de padrão e snapshots sobrevivem à recarga', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            [$servico, $cliente, $meta] = cenarioServicoCliente($banco, $ids);
            $perfil = perfilPersistenciaCliente($ids, ['alterar', 'consultar']);
            $entrega = uuidPersistenciaCliente($banco);
            $fiscal = uuidPersistenciaCliente($banco);
            foreach ([$entrega => 'Entrega', $fiscal => 'Fiscal'] as $id => $nome) {
                inserirPersistenciaCliente($banco, 'tipo_endereco', ['id' => $id, 'contratante_id' => $ids['contratante'], 'codigo' => $nome, 'nome' => $nome]);
            }
            $um = uuidPersistenciaCliente($banco);
            $dois = uuidPersistenciaCliente($banco);
            $inicio = new DateTimeImmutable('2026-02-01T00:00:00Z');
            $tipos = [['tipoId' => $entrega, 'padrao' => true], ['tipoId' => $fiscal, 'padrao' => true]];
            $primeiro = enderecoPersistenciaCliente($ids, $cliente, $um, $inicio, 'Praça Um')->corrigir(['tipos' => $tipos]);
            $segundo = enderecoPersistenciaCliente($ids, $cliente, $dois, $inicio, 'Praça Dois')->corrigir([
                'tipos' => [['tipoId' => $entrega, 'padrao' => false]],
            ]);
            $servico->adicionarEndereco($perfil, $cliente, $ids['unidade'], 1, $primeiro, $meta);
            $servico->adicionarEndereco($perfil, $cliente, $ids['unidade'], 2, $segundo, $meta);
            $servico->definirEnderecoPadrao($perfil, $cliente, $ids['unidade'], 3, $dois, $entrega, $meta);
            $carregado = array_column($servico->consultar($perfil, $cliente, $ids['unidade'])->enderecos(), null, 'id');
            igual(true, array_column($carregado[$um]->tipos, 'padrao', 'tipoId')[$fiscal]);
            igual(false, array_column($carregado[$um]->tipos, 'padrao', 'tipoId')[$entrega]);
            igual(true, array_column($carregado[$dois]->tipos, 'padrao', 'tipoId')[$entrega]);
            $hist = historicoPersistenciaCliente($banco, $cliente);
            igual(4, count($hist));
            foreach (['antes' => true, 'depois' => false] as $lado => $esperado) {
                $enderecos = array_column($hist[3][$lado]['enderecos'], null, 'id');
                igual($esperado, array_column($enderecos[$um]['tipos'], 'padrao', 'tipoId')[$entrega]);
                igual(!$esperado, array_column($enderecos[$dois]['tipos'], 'padrao', 'tipoId')[$entrega]);
            }
        });
    });

    $suite->adicionar('Vigências subsegundo sobrevivem à gravação e à edição de outro campo', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $banco->exec("SET LOCAL TIME ZONE 'Asia/Kolkata'");
            $ids = prepararPersistenciaCliente($banco);
            [$servico, $cliente, $meta] = cenarioServicoCliente($banco, $ids);
            $perfil = perfilPersistenciaCliente($ids, ['alterar', 'consultar']);
            $inicio = new DateTimeImmutable('2026-03-01T15:20:30.123456-03:00');
            $fim = $inicio->modify('+7 microseconds');
            $tipo = TipoDocumento::criar($ids['tipo_documento'], $ids['contratante'], 'cnpj', 'CNPJ');
            $documento = DocumentoCliente::criar(uuidPersistenciaCliente($banco), $ids['contratante'], $cliente, $tipo, '123', $inicio, $fim, 'portal');
            $endereco = enderecoPersistenciaCliente($ids, $cliente, uuidPersistenciaCliente($banco), $inicio, 'Rua')->encerrarEm($fim);
            $contato = new ContatoCliente(uuidPersistenciaCliente($banco), $ids['contratante'], $cliente, 'email', 'a@b.test', $inicio, $fim, 'portal');
            $servico->adicionarDocumento($perfil, $cliente, $ids['unidade'], 1, $documento, $meta);
            $servico->adicionarEndereco($perfil, $cliente, $ids['unidade'], 2, $endereco, $meta);
            $servico->adicionarContato($perfil, $cliente, $ids['unidade'], 3, $contato, $meta);
            $servico->alterar($perfil, $cliente, $ids['unidade'], 4, ['codigoErpPadrao' => 'ERP'], $meta);
            $obtido = $servico->consultar($perfil, $cliente, $ids['unidade']);
            foreach ([[$obtido->documentos()[0]->inicioEm(), $obtido->documentos()[0]->fimEm()],
                      [$obtido->enderecos()[0]->inicioEm, $obtido->enderecos()[0]->fimEm],
                      [$obtido->contatos()[0]->inicioEm, $obtido->contatos()[0]->fimEm]] as [$de, $ate]) {
                igual($inicio->format('U.u'), $de->format('U.u'));
                igual($fim->format('U.u'), $ate->format('U.u'));
            }
            $hist = historicoPersistenciaCliente($banco, $cliente);
            foreach (['antes', 'depois'] as $lado) {
                foreach (['documentos','enderecos','contatos'] as $colecao) {
                    $registro = $hist[4][$lado][$colecao][0];
                    foreach (['inicioEm' => $inicio, 'fimEm' => $fim] as $chave => $data) {
                        verdadeiro(preg_match('/\.\d{6}(?:Z|[+-]\d{2}:\d{2})$/D', $registro[$chave]) === 1);
                        igual($data->format('U.u'), (new DateTimeImmutable($registro[$chave]))->format('U.u'));
                    }
                }
            }
        });
    });

    $suite->adicionar('Leitura intercalada com commit retorna raiz e vínculo da mesma revisão', static function (): void {
        testarClienteEmDuasConexoes(static function (PDO $leitor, PDO $escritor, array $ids): void {
            $repositorio = new RepositorioClientesPdo($escritor);
            [, $id] = cenarioServicoCliente($escritor, $ids);
            $nova = $repositorio->obter($ids['contratante'], $id);
            $nova->alterarCodigoErpPadrao('RAIZ-V2');
            $nova->habilitarUnidade(ClienteUnidade::habilitar($ids['contratante'], $id, $ids['outra_unidade'], 'FILIAL-V2'));
            $gravou = false;
            $intercalar = static function (string $sql) use (&$gravou, $repositorio, $nova): void {
                if (!$gravou && preg_match('/\bFROM\s+cliente\s+c\b/i', $sql)) {
                    $gravou = true;
                    $repositorio->salvar($nova);
                }
            };
            $escritor->exec("SET lock_timeout = '2s'");
            $leitor->setAttribute(PDO::ATTR_STATEMENT_CLASS, [LeituraIntercaladaCliente::class, [$intercalar]]);
            $lido = (new RepositorioClientesPdo($leitor))->obter($ids['contratante'], $id);
            verdadeiro($gravou, 'A gravação deve ocorrer durante a leitura do agregado.');
            $versao = $lido->versao();
            verdadeiro(in_array($versao, [1, 2], true));
            igual($versao === 2 ? 'RAIZ-V2' : null, $lido->codigoErpPadrao());
            igual($versao === 2, $lido->habilitadoNaUnidade($ids['outra_unidade']));
            igual(2, $repositorio->obter($ids['contratante'], $id)->versao());
        });
    });

    $suite->adicionar('Catálogo da raiz e exceção da unidade usa uma visão mesmo em transação externa', static function (): void {
        testarClienteEmDuasConexoes(static function (PDO $leitor, PDO $escritor, array $ids): void {
            [, $id] = cenarioServicoCliente($escritor, $ids);
            $escritor->prepare('UPDATE cliente_unidade SET situacao_excecao_id = ? WHERE cliente_id = ?')->execute([$ids['situacao_ativa'], $id]);
            $alterou = false;
            $intercalar = static function (string $sql) use ($escritor, $ids, &$alterou): void {
                if (!$alterou && preg_match('/\bFROM\s+cliente\s+c\b/i', $sql)) {
                    $alterou = true;
                    $escritor->prepare('UPDATE situacao_cliente SET comportamento = ? WHERE id = ?')
                        ->execute(['bloqueado', $ids['situacao_ativa']]);
                }
            };
            $leitor->beginTransaction();
            $leitor->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            $leitor->query('SELECT 1')->fetchColumn();
            $escritor->exec("SET lock_timeout = '2s'");
            $leitor->setAttribute(PDO::ATTR_STATEMENT_CLASS, [LeituraIntercaladaCliente::class, [$intercalar]]);
            $lido = (new RepositorioClientesPdo($leitor))->obter($ids['contratante'], $id);
            verdadeiro($alterou);
            igual($lido->situacao()->id(), $lido->situacaoNaUnidade($ids['unidade'])->id());
            igual($lido->situacao()->comportamento(), $lido->situacaoNaUnidade($ids['unidade'])->comportamento());
            igual('bloqueado', $escritor->query("SELECT comportamento FROM situacao_cliente WHERE id = '{$ids['situacao_ativa']}'")->fetchColumn());
        });
    });

    foreach (['endereco' => 'padrao', 'contato' => 'principal'] as $especie => $marca) {
        $suite->adicionar("Regravação legada de {$especie} falha no DELETE e conserva os titulares de janeiro e março", static function () use ($especie, $marca): void {
            testarPersistenciaCliente(static function (PDO $banco) use ($especie, $marca): void {
                $ids = prepararPersistenciaCliente($banco);
                [, $cliente] = cenarioServicoCliente($banco, $ids);
                $base = ['contratante_id' => $ids['contratante'], 'cliente_id' => $cliente];
                $tipo = $ids['tipo_contato'];
                if ($especie === 'endereco') {
                    $tipo = uuidPersistenciaCliente($banco);
                    inserirPersistenciaCliente($banco, 'tipo_endereco', ['id' => $tipo,
                        'contratante_id' => $ids['contratante'], 'codigo' => 'entrega', 'nome' => 'Entrega']);
                }
                $tabela = "cliente_{$especie}_tipo";
                $titular = "cliente_{$especie}_id";
                $tipoId = "tipo_{$especie}_id";
                $a = uuidPersistenciaCliente($banco);
                $b = uuidPersistenciaCliente($banco);
                $vinculosLegados = [];
                foreach ([$a => '{[2026-01-01T00:00:00Z,2026-03-01T00:00:00Z)}', $b => '{[2026-03-01T00:00:00Z,)}'] as $id => $periodos) {
                    $dados = $especie === 'endereco' ? ['pais_id' => $ids['pais'], 'logradouro' => 'Rua', 'numero' => '10']
                        : ['meio' => 'email', 'valor' => 'fiscal@example.test'];
                    inserirPersistenciaCliente($banco, "cliente_{$especie}", $base + $dados + [
                        'id' => $id, 'inicio_em' => '2026-01-01T00:00:00Z', 'origem' => 'portal',
                    ]);
                    $legado = $base + [$titular => $id, $tipoId => $tipo, $marca => $id === $b ? 'true' : 'false'];
                    $vinculosLegados[] = $legado;
                    inserirPersistenciaCliente($banco, $tabela, $legado + ['periodos_preferencia' => $periodos]);
                }

                $repositorio = new RepositorioClientesPdo($banco);
                $repositorio->salvar($repositorio->obter($ids['contratante'], $cliente));
                $preferido = $banco->prepare("SELECT {$titular} FROM {$tabela}
                    WHERE cliente_id = ? AND periodos_preferencia @> CAST(? AS timestamptz)");
                $conferir = static function () use ($preferido, $cliente, $a, $b): void {
                    foreach (['2026-01-01T00:00:00Z' => $a, '2026-03-01T00:00:00Z' => $b] as $data => $id) {
                        $preferido->execute([$cliente, $data]);
                        igual([$id], $preferido->fetchAll(PDO::FETCH_COLUMN));
                    }
                };
                $conferir();

                $banco->exec('SAVEPOINT gravacao_antiga');
                $reinserindo = false;
                try {
                    $banco->prepare('UPDATE cliente SET versao = versao + 1 WHERE id = ?')->execute([$cliente]);
                    $exclusao = "DELETE FROM {$tabela} WHERE contratante_id = ? AND cliente_id = ?";
                    if ($especie === 'contato') {
                        $apagar = $banco->prepare("{$exclusao} AND {$titular} = ?");
                        foreach ([$a, $b] as $id) {
                            $apagar->execute([$ids['contratante'], $cliente, $id]);
                        }
                    } else {
                        $banco->prepare($exclusao)->execute([$ids['contratante'], $cliente]);
                    }
                    $reinserindo = true;
                    foreach ($vinculosLegados as $legado) {
                        inserirPersistenciaCliente($banco, $tabela, $legado);
                    }
                    throw new RuntimeException("A regravação sem períodos foi aceita em {$tabela}.");
                } catch (PDOException $erro) {
                    igual(false, $reinserindo, 'A proteção deve recusar a exclusão antes da reinserção.');
                    igual('55000', $erro->getCode(), $erro->getMessage());
                    verdadeiro(str_contains($erro->getMessage(), $tabela) && str_contains($erro->getMessage(), 'periodos_preferencia'),
                        'A mensagem deve identificar o vínculo e o campo temporal.');
                } finally {
                    $banco->exec('ROLLBACK TO SAVEPOINT gravacao_antiga');
                    $banco->exec('RELEASE SAVEPOINT gravacao_antiga');
                }
                $conferir();
                $carregado = $repositorio->obter($ids['contratante'], $cliente);
                igual(2, $carregado->versao());

                // Uma falha de FK depois da limpeza do escritor atual também deve restaurar a revisão inteira.
                $inexistente = uuidPersistenciaCliente($banco);
                if ($especie === 'endereco') {
                    $registro = $carregado->enderecos()[0];
                    $extra = ['tipoId' => $inexistente, 'padrao' => false];
                    $carregado->atualizarEndereco($registro->corrigir(['tipos' => [...$registro->tipos, $extra]]));
                } else {
                    $registro = $carregado->contatos()[0];
                    $extra = ['tipo' => new TipoContato($inexistente, $ids['contratante'], 'extra', 'Extra', true), 'principal' => false];
                    $carregado->atualizarContato($registro->corrigir(['tipos' => [...$registro->tipos, $extra]]));
                }
                $erro = lanca(PDOException::class, fn () => $repositorio->salvar($carregado));
                igual('23503', $erro->getCode(), $erro->getMessage());
                igual(2, $repositorio->obter($ids['contratante'], $cliente)->versao());
                $conferir();
            });
        });
    }
};
