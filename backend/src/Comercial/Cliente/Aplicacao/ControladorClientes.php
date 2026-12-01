<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Aplicacao;

use Closure;
use DateMalformedStringException;
use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;
use PDO;
use PDOException;
use Portal\Comercial\Cliente\Dominio\AplicativoComunicacao;
use Portal\Comercial\Cliente\Dominio\Cliente;
use Portal\Comercial\Cliente\Dominio\ClienteNaoEncontrado;
use Portal\Comercial\Cliente\Dominio\CatalogoEmUso;
use Portal\Comercial\Cliente\Dominio\ClienteUnidade;
use Portal\Comercial\Cliente\Dominio\ContatoCliente;
use Portal\Comercial\Cliente\Dominio\PreferenciaTemporal;
use Portal\Comercial\Cliente\Dominio\DadosClienteIncompletos;
use Portal\Comercial\Cliente\Dominio\DocumentoCliente;
use Portal\Comercial\Cliente\Dominio\EnderecoCliente;
use Portal\Comercial\Cliente\Dominio\FiltroClientes;
use Portal\Comercial\Cliente\Dominio\SituacaoCliente;
use Portal\Comercial\Cliente\Dominio\TipoContato;
use Portal\Comercial\Cliente\Dominio\TipoDocumento;
use Portal\Core\Confiabilidade\ConflitoVersao;
use Portal\Core\Confiabilidade\MetadadosOperacao;
use Portal\Core\Seguranca\AcessoNegado;
use Portal\Core\Seguranca\ContextoAcesso;
use Portal\Core\Seguranca\ExtratorContextoAcessoHttp;
use Portal\Core\Seguranca\TokenInvalido;
use RuntimeException;
use Throwable;

final class ControladorClientes
{
    private const array CAMPOS_CORRECAO = [
        'documentos' => ['valor'],
        'enderecos' => ['paisId', 'estadoId', 'cidadeId', 'bairroId', 'cep', 'logradouro', 'numero',
            'complemento', 'semNumero', 'cepGenerico', 'latitude', 'longitude', 'origem'],
        'contatos' => ['meio', 'valor', 'origem'],
    ];

    /** @var Closure(): string */
    private Closure $gerarUuid;
    /** @var Closure(): DateTimeImmutable */
    private Closure $agora;

    public function __construct(
        private readonly PDO $pdo,
        private readonly ServicoClientes $servico,
        private readonly ExtratorContextoAcessoHttp $extrator,
        callable $gerarUuid,
        callable $agora,
    ) {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->gerarUuid = Closure::fromCallable($gerarUuid);
        $this->agora = Closure::fromCallable($agora);
    }

    /**
     * @param array<string, string|string[]> $cabecalhos
     * @param array<string, mixed> $consulta
     * @param array<string, mixed>|\stdClass $corpo Árvore JSON recebida ou mapa do chamador interno.
     */
    public function rotear(
        string $metodo,
        string $caminho,
        array $cabecalhos,
        array $consulta,
        array|\stdClass $corpo,
        string $correlacao,
    ): RespostaCliente {
        $metodo = strtoupper($metodo);
        $caminho = '/' . trim($caminho, '/');

        $cargaOriginal = $corpo;
        if ($corpo instanceof \stdClass) {
            $corpo = get_object_vars($corpo);
            // Os construtores recebem mapas de campos; o hash usa a árvore original.
            foreach (['tipos', 'finalidades'] as $campo) {
                if (is_array($corpo[$campo] ?? null)) {
                    $corpo[$campo] = array_map(static fn (mixed $item): mixed =>
                        $item instanceof \stdClass ? get_object_vars($item) : $item, $corpo[$campo]);
                }
            }
        }
        try {
            $escrever = function (Closure $acao) use ($cabecalhos, $corpo, $cargaOriginal, $metodo, $caminho, $correlacao): RespostaCliente {
                $contexto = $this->extrator->extrair($cabecalhos);
                $unidade = $this->unidade($corpo);
                return (new IdempotenciaHttpCliente($this->pdo, $this->servico))->executar(
                    $contexto, $unidade, $metodo . ' ' . strtolower($caminho),
                    $this->cabecalho($cabecalhos, 'Idempotency-Key'), $cargaOriginal, $correlacao,
                    static function () use ($corpo, $acao): RespostaCliente {
                        ValidadorEntradaCliente::corpo($corpo);
                        return $acao();
                    },
                );
            };
            if (preg_match('#^/api/clientes/catalogos/([a-z0-9-]+)$#', $caminho, $partes) === 1) {
                return $metodo === 'GET'
                    ? $this->listarCatalogo($partes[1], $cabecalhos, $consulta, $correlacao)
                    : $this->metodoNaoPermitido($correlacao);
            }

            if ($caminho === '/api/clientes/delta') {
                return $metodo === 'GET' ? $this->delta($cabecalhos, $consulta, $correlacao)
                    : $this->metodoNaoPermitido($correlacao);
            }

            if ($caminho === '/api/clientes') {
                return match ($metodo) {
                    'GET' => $this->listar($cabecalhos, $consulta, $correlacao),
                    'POST' => $escrever(fn () => $this->criar($cabecalhos, $corpo, $correlacao)),
                    default => $this->metodoNaoPermitido($correlacao),
                };
            }

            $uuid = '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[1-8][0-9a-fA-F]{3}-[89abAB][0-9a-fA-F]{3}-[0-9a-fA-F]{12}';
            if (preg_match("#^/api/clientes/catalogos/([a-z0-9-]+)/({$uuid})$#", $caminho, $partes) === 1) {
                return $metodo === 'PUT'
                    ? $escrever(fn () => $this->manterCatalogo($partes[1], $partes[2], $cabecalhos, $corpo, $correlacao))
                    : $this->metodoNaoPermitido($correlacao);
            }

            if (preg_match("#^/api/clientes/({$uuid})/(contatos)/({$uuid})/principal$#", $caminho, $partes) === 1
                || preg_match("#^/api/clientes/({$uuid})/(enderecos)/({$uuid})/padrao$#", $caminho, $partes) === 1) {
                return $metodo === 'POST'
                    ? $escrever(fn () => $this->definirPreferencia($partes[1], $partes[3], $partes[2] === 'contatos', $cabecalhos, $corpo, $correlacao))
                    : $this->metodoNaoPermitido($correlacao);
            }

            if (preg_match("#^/api/clientes/({$uuid})/historico$#", $caminho, $partes) === 1) {
                return $metodo === 'GET' ? $this->historico($partes[1], $cabecalhos, $consulta, $correlacao)
                    : $this->metodoNaoPermitido($correlacao);
            }
            if (preg_match("#^/api/clientes/({$uuid})$#", $caminho, $partes) === 1) {
                return match ($metodo) {
                    'GET' => $this->consultar($partes[1], $cabecalhos, $consulta, $correlacao),
                    'PATCH' => $escrever(fn () => $this->alterar($partes[1], $cabecalhos, $corpo, $correlacao)),
                    default => $this->metodoNaoPermitido($correlacao),
                };
            }

            if (preg_match("#^/api/clientes/({$uuid})/(unidades|documentos|enderecos|contatos)$#", $caminho, $partes) === 1) {
                if ($metodo === 'GET') {
                    return $this->listarFilhos($partes[1], $partes[2], $cabecalhos, $consulta, $correlacao);
                }
                if ($metodo === 'POST') {
                    return match ($partes[2]) {
                        'unidades' => $escrever(fn () => $this->habilitarUnidade($partes[1], $cabecalhos, $corpo, $correlacao)),
                        'documentos' => $escrever(fn () => $this->adicionarDocumento($partes[1], $cabecalhos, $corpo, $correlacao)),
                        'enderecos' => $escrever(fn () => $this->adicionarEndereco($partes[1], $cabecalhos, $corpo, $correlacao)),
                        'contatos' => $escrever(fn () => $this->adicionarContato($partes[1], $cabecalhos, $corpo, $correlacao)),
                        default => $this->metodoNaoPermitido($correlacao),
                    };
                }

                return $this->metodoNaoPermitido($correlacao);
            }

            if (preg_match("#^/api/clientes/({$uuid})/(documentos|enderecos|contatos)/({$uuid})$#", $caminho, $partes) === 1) {
                return $metodo === 'PATCH'
                    ? $escrever(fn () => $this->corrigir($partes[1], $partes[2], $partes[3], $cabecalhos, $corpo, $correlacao))
                    : $this->metodoNaoPermitido($correlacao);
            }

            if (preg_match("#^/api/clientes/({$uuid})/(documentos|enderecos|contatos)/({$uuid})/substituicoes$#", $caminho, $partes) === 1) {
                return $metodo === 'POST'
                    ? $escrever(fn () => $this->substituir($partes[1], $partes[2], $partes[3], $cabecalhos, $corpo, $correlacao))
                    : $this->metodoNaoPermitido($correlacao);
            }

            return RespostaCliente::erro(404, 'nao_encontrado', 'Rota não encontrada.', $correlacao);
        } catch (TokenInvalido) {
            return RespostaCliente::erro(401, 'autenticacao_necessaria', 'Token de acesso ausente ou inválido.', $correlacao);
        } catch (ClienteNaoEncontrado|\OutOfBoundsException) {
            return RespostaCliente::erro(404, 'cliente_nao_encontrado', 'Cliente não encontrado.', $correlacao);
        } catch (AcessoNegado) {
            return RespostaCliente::erro(403, 'acesso_negado', 'Operação não autorizada.', $correlacao);
        } catch (ConflitoVersao $erro) {
            return RespostaCliente::erro(409, 'conflito_versao', $erro->getMessage(), $correlacao);
        } catch (CatalogoEmUso $erro) {
            return RespostaCliente::erro(409, 'catalogo_em_uso', $erro->getMessage(), $correlacao);
        } catch (DadosClienteIncompletos $erro) {
            return RespostaCliente::erro(422, 'dados_incompletos', $erro->getMessage(), $correlacao);
        } catch (PDOException $erro) {
            if (in_array($erro->getCode(), ['23505', '23P01'], true)) {
                return RespostaCliente::erro(409, 'conflito_dados', 'O cadastro conflita com o estado atual.', $correlacao);
            }
            if (in_array($erro->getCode(), ['22P02', '22001', '22003', '22007', '22008', '23502', '23514'], true)) {
                return RespostaCliente::erro(422, 'dados_invalidos', 'Valor inválido para o cadastro.', $correlacao);
            }
            return RespostaCliente::erro(500, 'erro_interno', 'Não foi possível concluir a operação.', $correlacao);
        } catch (InvalidArgumentException|DomainException|DateMalformedStringException $erro) {
            return RespostaCliente::erro(422, 'dados_invalidos', $erro->getMessage(), $correlacao);
        } catch (RuntimeException $erro) {
            if ($erro->getMessage() === 'Cliente não encontrado.') {
                return RespostaCliente::erro(404, 'cliente_nao_encontrado', $erro->getMessage(), $correlacao);
            }
            return RespostaCliente::erro(500, 'erro_interno', 'Não foi possível concluir a operação.', $correlacao);
        } catch (Throwable) {
            return RespostaCliente::erro(500, 'erro_interno', 'Não foi possível concluir a operação.', $correlacao);
        }
    }

    /** @param array<string, string|string[]> $cabecalhos @param array<string, mixed> $consulta */
    public function listar(array $cabecalhos, array $consulta, string $correlacao): RespostaCliente
    {
        $contexto = $this->extrator->extrair($cabecalhos);
        $unidadeId = $this->unidade($consulta);
        $limite = $this->inteiro($consulta['limite'] ?? 50, 'limite');
        $deslocamento = $this->inteiro($consulta['deslocamento'] ?? 0, 'deslocamento');
        $texto = $this->textoOpcional($consulta['texto'] ?? null, 'texto');
        $situacaoId = isset($consulta['situacaoId']) ? ValidadorEntradaCliente::uuid($consulta['situacaoId'], 'situacaoId') : null;
        $clientes = $this->servico->listar(
            $contexto,
            $unidadeId,
            new FiltroClientes($contexto->contratanteId, $texto, $situacaoId, $limite, $deslocamento),
        );

        $conflitos = $this->clientesComConflito($clientes, $unidadeId);
        return RespostaCliente::sucesso(200, [
            'itens' => array_map(fn (Cliente $cliente): array => $this->serializar($cliente, $unidadeId, $conflitos), $clientes),
            'limite' => $limite,
            'deslocamento' => $deslocamento,
        ], $correlacao);
    }

    private function delta(array $cabecalhos, array $consulta, string $correlacao): RespostaCliente
    {
        $contexto = $this->extrator->extrair($cabecalhos);
        $unidade = $this->unidade($consulta);
        $this->servico->autorizarConsulta($contexto, $unidade);
        $cursor = $this->inteiro($consulta['cursor'] ?? 0, 'cursor');
        if ($cursor < 0) {
            throw new InvalidArgumentException('Cursor inválido.');
        }
        $propria = !$this->pdo->inTransaction();
        if ($propria) {
            $this->pdo->beginTransaction();
        }
        try {
            if ($propria) {
                $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            }
            $escopo = [$contexto->contratanteId, $contexto->usuarioId, $unidade];
            $anterior = [];
            if ($cursor > 0) {
                $ler = $this->pdo->prepare('SELECT manifesto FROM cursor_delta_cliente
                    WHERE contratante_id = ? AND usuario_id = ? AND unidade_id = ? AND cursor = ?');
                $ler->execute([...$escopo, $cursor]);
                $conteudo = $ler->fetchColumn();
                if ($conteudo === false) {
                    throw new InvalidArgumentException('Cursor indisponível para esta sessão.');
                }
                $anterior = json_decode($conteudo, true, flags: JSON_THROW_ON_ERROR);
            }
            $atual = [];
            $alteracoes = [];
            $deslocamento = 0;
            do {
                $pagina = $this->servico->listar($contexto, $unidade,
                    new FiltroClientes($contexto->contratanteId, limite: 200, deslocamento: $deslocamento));
                $revogados = $this->foraDoEscopoOffline($contexto, $pagina);
                $conflitos = $this->clientesComConflito($pagina, $unidade);
                foreach ($pagina as $cliente) {
                    if (isset($revogados[$cliente->id()])) {
                        continue;
                    }
                    $dados = $this->serializar($cliente, $unidade, $conflitos);
                    $id = $cliente->id();
                    $atual[$id] = ['hash' => hash('sha256', json_encode($dados, JSON_THROW_ON_ERROR)),
                        'versao' => $cliente->versao()];
                    if (($anterior[$id]['hash'] ?? null) !== $atual[$id]['hash']) {
                        $alteracoes[] = ['registroId' => $id, 'versao' => $cliente->versao(),
                            'excluido' => false, 'dados' => $dados];
                    }
                }
                $deslocamento += count($pagina);
            } while (count($pagina) === 200);
            foreach (array_diff_key($anterior, $atual) as $id => $retirado) {
                $alteracoes[] = ['registroId' => $id, 'versao' => $retirado['versao'], 'excluido' => true, 'dados' => []];
            }
            $proximo = $cursor;
            if ($alteracoes !== []) {
                $gravar = $this->pdo->prepare('INSERT INTO cursor_delta_cliente
                    (contratante_id, usuario_id, unidade_id, manifesto) VALUES (?, ?, ?, ?) RETURNING cursor');
                $gravar->execute([...$escopo, json_encode($atual, JSON_THROW_ON_ERROR)]);
                $proximo = (int) $gravar->fetchColumn();
            }
            if ($propria) {
                $this->pdo->commit();
            }
            return RespostaCliente::sucesso(200, ['cursorBase' => $cursor, 'cursor' => $proximo,
                'alteracoes' => $alteracoes], $correlacao);
        } catch (Throwable $erro) {
            if ($propria && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $erro;
        }
    }

    /** @param array<string, string|string[]> $cabecalhos @param array<string, mixed> $consulta */
    public function consultar(string $clienteId, array $cabecalhos, array $consulta, string $correlacao): RespostaCliente
    {
        $contexto = $this->extrator->extrair($cabecalhos);
        $cliente = $this->servico->consultar($contexto, $clienteId, $this->unidade($consulta));

        return RespostaCliente::sucesso(200, $this->serializar($cliente, $this->unidade($consulta)), $correlacao, $cliente->versao());
    }

    /** @param array<string, string|string[]> $cabecalhos @param array<string, mixed> $corpo */
    public function criar(array $cabecalhos, array $corpo, string $correlacao): RespostaCliente
    {
        $contexto = $this->extrator->extrair($cabecalhos);
        $cliente = $this->servico->criar(
            $contexto,
            new ComandoCriarCliente(
                isset($corpo['id']) && is_string($corpo['id']) ? $corpo['id'] : ($this->gerarUuid)(),
                $contexto->contratanteId,
                $this->texto($corpo, 'unidadeId'),
                $this->texto($corpo, 'nomeAbreviado'),
                $this->texto($corpo, 'razaoSocial'),
                $this->situacaoAtiva($contexto->contratanteId),
                array_key_exists('codigoErpPadrao', $corpo)
                    ? $this->textoOpcional($corpo['codigoErpPadrao'], 'codigoErpPadrao')
                    : null,
            ),
            $this->metadados($cabecalhos, $correlacao),
        );

        return RespostaCliente::sucesso(201, $this->serializar($cliente, $this->unidade($corpo)), $correlacao, $cliente->versao());
    }

    /** @param array<string, string|string[]> $cabecalhos @param array<string, mixed> $corpo */
    public function alterar(string $clienteId, array $cabecalhos, array $corpo, string $correlacao): RespostaCliente
    {
        $contexto = $this->extrator->extrair($cabecalhos);
        $unidade = $this->unidade($corpo);
        $versao = $this->inteiro($corpo['versao'] ?? null, 'versao');
        $dados = array_diff_key($corpo, array_flip(['id', 'unidadeId', 'versao', 'situacaoPadraoId']));
        $meta = $this->metadados($cabecalhos, $correlacao);
        if (array_key_exists('situacaoPadraoId', $corpo)) {
            $situacao = $this->carregarSituacao($contexto->contratanteId, $this->texto($corpo, 'situacaoPadraoId'));
            $cliente = $dados === []
                ? $this->servico->alterarSituacao($contexto, $clienteId, $unidade, $versao, $situacao, $meta)
                : $this->servico->alterarCadastroESituacao($contexto, $clienteId, $unidade, $versao, $dados, $situacao, $meta);
        } else {
            $cliente = $this->servico->alterar($contexto, $clienteId, $unidade, $versao, $dados, $meta);
        }

        return RespostaCliente::sucesso(200, $this->serializar($cliente, $this->unidade($corpo)), $correlacao, $cliente->versao());
    }

    /** @param array<string, string|string[]> $cabecalhos @param array<string, mixed> $consulta */
    public function listarFilhos(
        string $clienteId,
        string $colecao,
        array $cabecalhos,
        array $consulta,
        string $correlacao,
    ): RespostaCliente {
        $contexto = $this->extrator->extrair($cabecalhos);
        $cliente = $this->servico->consultar($contexto, $clienteId, $this->unidade($consulta));
        $unidade = $this->unidade($consulta);
        $itens = match ($colecao) {
            'unidades' => $this->unidadesSelecionadas($cliente, $unidade),
            'documentos' => array_map(fn (DocumentoCliente $item): array => $this->serializarDocumento($item), $cliente->documentos()),
            'enderecos' => array_map(fn (EnderecoCliente $item): array => $this->serializarEndereco($item), $cliente->enderecos()),
            'contatos' => array_map(fn (ContatoCliente $item): array => $this->serializarContato($item), $cliente->contatos()),
            default => throw new InvalidArgumentException('Coleção de Cliente inválida.'),
        };

        return RespostaCliente::sucesso(200, [
            'itens' => $itens,
            'versao' => $cliente->versao(),
        ], $correlacao, $cliente->versao());
    }

    /** @param array<string, string|string[]> $cabecalhos @param array<string, mixed> $corpo */
    public function adicionarDocumento(
        string $clienteId,
        array $cabecalhos,
        array $corpo,
        string $correlacao,
    ): RespostaCliente {
        $contexto = $this->extrator->extrair($cabecalhos);
        $cliente = $this->servico->adicionarDocumento(
            $contexto,
            $clienteId,
            $this->unidade($corpo),
            $this->inteiro($corpo['versao'] ?? null, 'versao'),
            $this->novoDocumento($contexto, $clienteId, $corpo),
            $this->metadados($cabecalhos, $correlacao),
        );

        return RespostaCliente::sucesso(201, $this->serializar($cliente, $this->unidade($corpo)), $correlacao, $cliente->versao());
    }

    /** @param array<string, string|string[]> $cabecalhos @param array<string, mixed> $corpo */
    public function adicionarEndereco(
        string $clienteId,
        array $cabecalhos,
        array $corpo,
        string $correlacao,
    ): RespostaCliente {
        $contexto = $this->extrator->extrair($cabecalhos);
        $cliente = $this->servico->adicionarEndereco(
            $contexto,
            $clienteId,
            $this->unidade($corpo),
            $this->inteiro($corpo['versao'] ?? null, 'versao'),
            $this->novoEndereco($contexto, $clienteId, $corpo),
            $this->metadados($cabecalhos, $correlacao),
        );

        return RespostaCliente::sucesso(201, $this->serializar($cliente, $this->unidade($corpo)), $correlacao, $cliente->versao());
    }

    /** @param array<string, string|string[]> $cabecalhos @param array<string, mixed> $corpo */
    public function adicionarContato(
        string $clienteId,
        array $cabecalhos,
        array $corpo,
        string $correlacao,
    ): RespostaCliente {
        $contexto = $this->extrator->extrair($cabecalhos);
        $cliente = $this->servico->adicionarContato(
            $contexto,
            $clienteId,
            $this->unidade($corpo),
            $this->inteiro($corpo['versao'] ?? null, 'versao'),
            $this->novoContato($contexto, $clienteId, $corpo),
            $this->metadados($cabecalhos, $correlacao),
        );

        return RespostaCliente::sucesso(201, $this->serializar($cliente, $this->unidade($corpo)), $correlacao, $cliente->versao());
    }

    /**
     * @param array<string, string|string[]> $cabecalhos
     * @param array<string, mixed> $corpo
     */
    public function corrigir(
        string $clienteId,
        string $colecao,
        string $registroId,
        array $cabecalhos,
        array $corpo,
        string $correlacao,
    ): RespostaCliente {
        $contexto = $this->extrator->extrair($cabecalhos);
        $unidade = $this->unidade($corpo);
        $versao = $this->inteiro($corpo['versao'] ?? null, 'versao');
        $meta = $this->metadados($cabecalhos, $correlacao);
        $dados = array_diff_key($corpo, array_flip(['unidadeId', 'versao']));
        $permitidos = self::CAMPOS_CORRECAO[$colecao];
        if ($dados === [] || array_diff(array_keys($dados), $permitidos) !== []) {
            throw new InvalidArgumentException('Campos inválidos para a correção do registro.');
        }
        $cliente = match ($colecao) {
            'documentos' => $this->servico->corrigirDocumento($contexto, $clienteId, $unidade, $versao, $registroId,
                $this->texto($dados, 'valor'), $meta),
            'enderecos' => $this->servico->corrigirEndereco($contexto, $clienteId, $unidade, $versao, $registroId, $dados, $meta),
            'contatos' => $this->servico->corrigirContato($contexto, $clienteId, $unidade, $versao, $registroId, $dados, $meta),
        };

        return RespostaCliente::sucesso(200, $this->serializar($cliente, $this->unidade($corpo)), $correlacao, $cliente->versao());
    }

    /**
     * @param array<string, string|string[]> $cabecalhos
     * @param array<string, mixed> $corpo
     */
    public function substituir(
        string $clienteId,
        string $colecao,
        string $registroId,
        array $cabecalhos,
        array $corpo,
        string $correlacao,
    ): RespostaCliente {
        $contexto = $this->extrator->extrair($cabecalhos);
        $unidade = $this->unidade($corpo);
        $versao = $this->inteiro($corpo['versao'] ?? null, 'versao');
        $meta = $this->metadados($cabecalhos, $correlacao);
        $extras = match ($colecao) {
            'documentos' => ['tipoDocumentoId', 'origem'],
            'enderecos' => ['tipos'],
            'contatos' => ['finalidades', 'aplicativosComunicacaoIds'],
        };
        $permitidos = [...self::CAMPOS_CORRECAO[$colecao], ...$extras, 'id', 'inicioEm', 'fimEm', 'versao', 'unidadeId'];
        if (array_diff(array_keys($corpo), $permitidos) !== []) {
            throw new InvalidArgumentException('Campos inválidos para a substituição do registro.');
        }
        $this->texto($corpo, 'inicioEm');
        if ($colecao === 'documentos') {
            if (!array_key_exists('tipoDocumentoId', $corpo)) {
                $atual = $this->servico->consultarParaSubstituicao($contexto, $clienteId, $unidade, $versao);
                $corpo['tipoDocumentoId'] = $atual->documento($registroId)->tipo()->id();
            }
            $cliente = $this->servico->substituirDocumento($contexto, $clienteId, $unidade, $versao, $registroId,
                $this->novoDocumento($contexto, $clienteId, $corpo), $meta);
        } elseif ($colecao === 'enderecos') {
            $cliente = $this->servico->substituirEndereco($contexto, $clienteId, $unidade, $versao, $registroId,
                $this->novoEndereco($contexto, $clienteId, $corpo), $meta);
        } else {
            $atual = $this->servico->consultarParaSubstituicao($contexto, $clienteId, $unidade, $versao);
            $cliente = $this->servico->substituirContato($contexto, $clienteId, $unidade, $versao, $registroId,
                $this->novoContato($contexto, $clienteId, $corpo, $atual->contato($registroId)), $meta);
        }

        return RespostaCliente::sucesso(201, $this->serializar($cliente, $this->unidade($corpo)), $correlacao, $cliente->versao());
    }

    /** @param array<string, string|string[]> $cabecalhos @param array<string, mixed> $consulta */
    public function listarCatalogo(
        string $catalogo,
        array $cabecalhos,
        array $consulta,
        string $correlacao,
    ): RespostaCliente {
        $contexto = $this->extrator->extrair($cabecalhos);
        $this->servico->autorizarConsulta($contexto, $this->unidade($consulta));
        $mapa = [
            'situacoes' => ['situacao_cliente', 'codigo'],
            'tipos-documento' => ['tipo_documento', 'codigo'],
            'paises' => ['pais', 'NULL'],
            'estados' => ['estado', 'NULL'],
            'cidades' => ['cidade', 'codigo_ibge'],
            'bairros' => ['bairro', 'NULL'],
            'tipos-endereco' => ['tipo_endereco', 'codigo'],
            'tipos-contato' => ['tipo_contato', 'codigo'],
            'aplicativos-comunicacao' => ['aplicativo_comunicacao', 'codigo'],
        ];
        if (!isset($mapa[$catalogo])) {
            return RespostaCliente::erro(404, 'catalogo_nao_encontrado', 'Catálogo não encontrado.', $correlacao);
        }
        [$tabela, $colunaCodigo] = $mapa[$catalogo];
        $codigoSql = $colunaCodigo === 'NULL' ? 'NULL::text' : $colunaCodigo;
        $comando = $this->pdo->prepare(
            "SELECT id, nome, {$codigoSql} AS codigo,
                    COALESCE((SELECT MAX(a.versao_nova) FROM auditoria_alteracao a
                              WHERE a.contratante_id = item.contratante_id AND a.tipo = :tipo AND a.registro_id = item.id), 0) AS versao
               FROM {$tabela} item
              WHERE contratante_id = :contratante AND ativo ORDER BY lower(nome), id",
        );
        $comando->execute(['contratante' => $contexto->contratanteId, 'tipo' => 'catalogo_cliente/' . $catalogo]);
        $itens = array_map(static fn (array $linha): array => [
            'id' => (string) $linha['id'],
            'nome' => (string) $linha['nome'],
            'versao' => (int) $linha['versao'],
            'codigo' => $linha['codigo'] === null ? null : (string) $linha['codigo'],
        ], $comando->fetchAll(PDO::FETCH_ASSOC));

        return RespostaCliente::sucesso(200, ['itens' => $itens], $correlacao);
    }

    private function historico(string $id, array $cabecalhos, array $consulta, string $correlacao): RespostaCliente
    {
        $contexto = $this->extrator->extrair($cabecalhos);
        $unidade = $this->unidade($consulta);
        $limite = $this->inteiro($consulta['limite'] ?? 50, 'limite');
        $deslocamento = $this->inteiro($consulta['deslocamento'] ?? 0, 'deslocamento');
        if ($limite < 1 || $limite > 200 || $deslocamento < 0) {
            throw new InvalidArgumentException('Paginação do histórico inválida.');
        }
        $historico = $this->servico->consultarHistorico($contexto, $id, $unidade, $limite, $deslocamento);
        $itens = [];
        foreach ($historico as $linha) {
            $evento = ['versaoAnterior' => (int) $linha['versao_anterior'], 'versaoNova' => (int) $linha['versao_nova'],
                'correlacao' => $linha['correlacao'], 'ocorridoEm' => (new DateTimeImmutable($linha['ocorrido_em']))->format(DATE_ATOM)];
            foreach (['antes', 'depois'] as $campo) {
                $dados = $linha[$campo];
                unset($dados['contratanteId']);
                if (isset($dados['unidades'])) {
                    $dados['unidades'] = array_values(array_filter($dados['unidades'],
                        static fn (array $vinculo): bool => $vinculo['unidadeId'] === $unidade));
                }
                $evento[$campo] = (object) $dados;
            }
            $itens[] = $evento;
        }
        return RespostaCliente::sucesso(200, ['itens' => $itens, 'limite' => $limite,
            'deslocamento' => $deslocamento], $correlacao);
    }

    private function habilitarUnidade(string $clienteId, array $cabecalhos, array $corpo, string $correlacao): RespostaCliente
    {
        $contexto = $this->extrator->extrair($cabecalhos);
        $situacao = isset($corpo['situacaoExcecaoId'])
            ? $this->carregarSituacao($contexto->contratanteId, $this->texto($corpo, 'situacaoExcecaoId')) : null;
        $vinculo = ClienteUnidade::habilitar($contexto->contratanteId, $clienteId, $this->texto($corpo, 'unidadeId'),
            $this->textoOpcional($corpo['codigoErpExcecao'] ?? null, 'codigoErpExcecao'), $situacao);
        $cliente = $this->servico->habilitarUnidade($contexto, $clienteId, $this->inteiro($corpo['versao'] ?? null, 'versao'),
            $vinculo, $this->metadados($cabecalhos, $correlacao));
        return RespostaCliente::sucesso(200, $this->serializar($cliente, $this->unidade($corpo)), $correlacao, $cliente->versao());
    }

    private function definirPreferencia(string $clienteId, string $registroId, bool $contato, array $cabecalhos,
        array $corpo, string $correlacao): RespostaCliente
    {
        $contexto = $this->extrator->extrair($cabecalhos);
        $unidade = $this->unidade($corpo);
        $versao = $this->inteiro($corpo['versao'] ?? null, 'versao');
        $tipo = $this->texto($corpo, 'tipoId');
        $momento = isset($corpo['momento']) ? new DateTimeImmutable($this->texto($corpo, 'momento')) : ($this->agora)();
        $meta = $this->metadados($cabecalhos, $correlacao);
        $cliente = $contato
            ? $this->servico->definirContatoPrincipal($contexto, $clienteId, $unidade, $versao, $registroId, $tipo, $meta, $momento)
            : $this->servico->definirEnderecoPadrao($contexto, $clienteId, $unidade, $versao, $registroId, $tipo, $meta, $momento);
        return RespostaCliente::sucesso(200, $this->serializar($cliente, $this->unidade($corpo)), $correlacao, $cliente->versao());
    }

    private function manterCatalogo(string $catalogo, string $id, array $cabecalhos, array $corpo, string $correlacao): RespostaCliente
    {
        $contexto = $this->extrator->extrair($cabecalhos);
        $versao = $this->inteiro($corpo['versao'] ?? null, 'versao');
        if ($versao < 0) {
            throw new InvalidArgumentException('A versão do catálogo deve ser zero ou positiva.');
        }
        $item = $this->servico->manterCatalogo($contexto, $this->unidade($corpo), $catalogo, $id,
            array_diff_key($corpo, array_flip(['versao', 'unidadeId'])), $this->metadados($cabecalhos, $correlacao), $versao);
        unset($item['contratante_id']);
        return RespostaCliente::sucesso(200, $item, $correlacao, $item['versao']);
    }

    private function metodoNaoPermitido(string $correlacao): RespostaCliente
    {
        return RespostaCliente::erro(405, 'metodo_nao_permitido', 'Método não permitido para a rota.', $correlacao);
    }

    private function unidade(array $dados): string
    {
        return ValidadorEntradaCliente::uuid($dados['unidadeId'] ?? null, 'unidadeId');
    }

    /** @param array<string, string|string[]> $cabecalhos */
    private function metadados(array $cabecalhos, string $correlacao): MetadadosOperacao
    {
        $par = $_SERVER['REMOTE_ADDR'] ?? null;
        $ip = filter_var($par, FILTER_VALIDATE_IP) ? $par : null;
        $proxies = array_filter(array_map('trim', explode(',', (string) getenv('PROXIES_CONFIAVEIS'))));
        if ($ip !== null && in_array($ip, $proxies, true)) {
            $cadeia = explode(',', $this->cabecalho($cabecalhos, 'X-Forwarded-For') ?? '');
            foreach (array_reverse($cadeia) as $anterior) {
                $anterior = trim($anterior);
                if (!filter_var($anterior, FILTER_VALIDATE_IP) || !in_array($ip, $proxies, true)) {
                    break;
                }
                $ip = $anterior;
            }
        }
        return new MetadadosOperacao(
            'administracao-clientes',
            $correlacao,
            'api',
            $ip,
            $this->cabecalho($cabecalhos, 'X-Sistema-Operacional'),
            $this->cabecalho($cabecalhos, 'X-Equipamento'),
        );
    }

    /** @param array<string, string|string[]> $cabecalhos */
    private function cabecalho(array $cabecalhos, string $procurado): ?string
    {
        foreach ($cabecalhos as $nome => $valor) {
            if (strcasecmp($nome, $procurado) === 0) {
                return is_array($valor) ? implode(',', $valor) : $valor;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $dados */
    private function texto(array $dados, string $campo): string
    {
        if (!array_key_exists($campo, $dados) || !is_string($dados[$campo]) || trim($dados[$campo]) === '') {
            throw new InvalidArgumentException("{$campo} é obrigatório.");
        }

        return $dados[$campo];
    }

    private function textoOpcional(mixed $valor, string $campo): ?string
    {
        if ($valor === null) {
            return null;
        }
        if (!is_string($valor)) {
            throw new InvalidArgumentException("{$campo} deve ser texto ou nulo.");
        }

        return trim($valor) === '' ? null : $valor;
    }

    private function inteiro(mixed $valor, string $campo): int
    {
        if (is_int($valor)) {
            return $valor;
        }
        if (is_string($valor) && preg_match('/^\d+$/D', $valor) === 1) {
            return (int) $valor;
        }

        throw new InvalidArgumentException("{$campo} deve ser inteiro.");
    }

    private function situacaoAtiva(string $contratanteId): SituacaoCliente
    {
        $comando = $this->pdo->prepare(
            "SELECT id, codigo, comportamento FROM situacao_cliente
              WHERE contratante_id = :contratante AND comportamento = 'ativo' AND ativo
              ORDER BY codigo, id LIMIT 1",
        );
        $comando->execute(['contratante' => $contratanteId]);
        $linha = $comando->fetch(PDO::FETCH_ASSOC);
        if ($linha === false) {
            throw new InvalidArgumentException('O contratante não possui situação ativa configurada.');
        }

        return SituacaoCliente::criar((string) $linha['id'], (string) $linha['codigo'], (string) $linha['comportamento']);
    }

    private function carregarSituacao(string $contratanteId, string $id): SituacaoCliente
    {
        $comando = $this->pdo->prepare(
            'SELECT id, codigo, comportamento FROM situacao_cliente
              WHERE contratante_id = :contratante AND id = :id AND ativo',
        );
        $comando->execute(['contratante' => $contratanteId, 'id' => $id]);
        $linha = $comando->fetch(PDO::FETCH_ASSOC);
        if ($linha === false) {
            throw new InvalidArgumentException('Situação de Cliente inválida.');
        }

        return SituacaoCliente::criar((string) $linha['id'], (string) $linha['codigo'], (string) $linha['comportamento']);
    }

    private function carregarTipoDocumento(string $contratanteId, string $id): TipoDocumento
    {
        $comando = $this->pdo->prepare(
            'SELECT id, codigo, nome, mascara, enviar_com_mascara, valor_padrao, ativo
               FROM tipo_documento WHERE contratante_id = :contratante AND id = :id',
        );
        $comando->execute(['contratante' => $contratanteId, 'id' => $id]);
        $linha = $comando->fetch(PDO::FETCH_ASSOC);
        if ($linha === false) {
            throw new InvalidArgumentException('Tipo de documento inválido.');
        }

        return TipoDocumento::criar(
            (string) $linha['id'],
            $contratanteId,
            (string) $linha['codigo'],
            (string) $linha['nome'],
            $linha['mascara'] === null ? null : (string) $linha['mascara'],
            (bool) $linha['enviar_com_mascara'],
            $linha['valor_padrao'] === null ? null : (string) $linha['valor_padrao'],
            (bool) $linha['ativo'],
        );
    }

    /** @param array<string, mixed> $corpo */
    private function novoDocumento(ContextoAcesso $contexto, string $clienteId, array $corpo): DocumentoCliente
    {
        return DocumentoCliente::criar(
            isset($corpo['id']) && is_string($corpo['id']) ? $corpo['id'] : ($this->gerarUuid)(),
            $contexto->contratanteId,
            $clienteId,
            $this->carregarTipoDocumento($contexto->contratanteId, $this->texto($corpo, 'tipoDocumentoId')),
            $this->texto($corpo, 'valor'),
            new DateTimeImmutable($this->texto($corpo, 'inicioEm')),
            isset($corpo['fimEm']) && is_string($corpo['fimEm']) ? new DateTimeImmutable($corpo['fimEm']) : null,
            isset($corpo['origem']) && is_string($corpo['origem']) ? $corpo['origem'] : 'api',
        );
    }

    /** @param array<string, mixed> $corpo */
    private function novoEndereco(ContextoAcesso $contexto, string $clienteId, array $corpo): EnderecoCliente
    {
        if (isset($corpo['tipos']) && !is_array($corpo['tipos'])) {
            throw new InvalidArgumentException('Tipos de endereço inválidos.');
        }
        $tipos = [];
        foreach ($corpo['tipos'] ?? [] as $vinculo) {
            if (!is_array($vinculo) || !is_bool($vinculo['padrao'] ?? false)) {
                throw new InvalidArgumentException('Tipo de endereço inválido.');
            }
            $tipos[] = ['tipoId' => $this->texto($vinculo, 'tipoId'), 'padrao' => $vinculo['padrao'] ?? false];
        }
        return new EnderecoCliente(
            isset($corpo['id']) && is_string($corpo['id']) ? $corpo['id'] : ($this->gerarUuid)(),
            $contexto->contratanteId,
            $clienteId,
            $this->texto($corpo, 'paisId'),
            isset($corpo['estadoId']) && is_string($corpo['estadoId']) ? $corpo['estadoId'] : null,
            isset($corpo['cidadeId']) && is_string($corpo['cidadeId']) ? $corpo['cidadeId'] : null,
            isset($corpo['bairroId']) && is_string($corpo['bairroId']) ? $corpo['bairroId'] : null,
            isset($corpo['cep']) && is_string($corpo['cep']) ? $corpo['cep'] : null,
            $this->texto($corpo, 'logradouro'),
            isset($corpo['numero']) && is_string($corpo['numero']) ? $corpo['numero'] : null,
            isset($corpo['complemento']) && is_string($corpo['complemento']) ? $corpo['complemento'] : null,
            (bool) ($corpo['semNumero'] ?? false),
            (bool) ($corpo['cepGenerico'] ?? false),
            isset($corpo['latitude']) ? (float) $corpo['latitude'] : null,
            isset($corpo['longitude']) ? (float) $corpo['longitude'] : null,
            isset($corpo['inicioEm']) && is_string($corpo['inicioEm'])
                ? new DateTimeImmutable($corpo['inicioEm'])
                : ($this->agora)(),
            isset($corpo['fimEm']) && is_string($corpo['fimEm']) ? new DateTimeImmutable($corpo['fimEm']) : null,
            isset($corpo['origem']) && is_string($corpo['origem']) ? $corpo['origem'] : 'api',
            $tipos,
        );
    }

    /** @param array<string, mixed> $corpo */
    private function novoContato(
        ContextoAcesso $contexto,
        string $clienteId,
        array $corpo,
        ?ContatoCliente $modelo = null,
    ): ContatoCliente {
        $inicio = isset($corpo['inicioEm']) ? new DateTimeImmutable($this->texto($corpo, 'inicioEm')) : ($this->agora)();
        $fim = isset($corpo['fimEm']) ? new DateTimeImmutable($this->texto($corpo, 'fimEm')) : null;
        $tipos = [];
        if ($modelo !== null && !array_key_exists('finalidades', $corpo)) {
            // O sucessor herda somente a interseção da preferência com sua vigência.
            $de = PreferenciaTemporal::data($inicio);
            $ate = $fim === null ? null : PreferenciaTemporal::data($fim);
            foreach ($modelo->tipos as $vinculo) {
                $tipo = $vinculo['tipo'];
                $periodos = [];
                foreach ($modelo->periodosPreferencia($tipo->id) as $periodo) {
                    $a = max($de, $periodo['inicioEm']);
                    $b = $periodo['fimEm'];
                    if ($ate !== null && ($b === null || $ate < $b)) {
                        $b = $ate;
                    }
                    if ($b === null || $a < $b) {
                        $periodos[] = ['inicioEm' => $a, 'fimEm' => $b];
                    }
                }
                $tipos[] = ['tipo' => $tipo, 'principal' => $periodos !== [], 'periodosPreferencia' => $periodos];
            }
        }
        if (isset($corpo['finalidades']) && is_array($corpo['finalidades'])) {
            $tipos = [];
            foreach ($corpo['finalidades'] as $finalidade) {
                if (!is_array($finalidade)) {
                    throw new InvalidArgumentException('Finalidade de contato inválida.');
                }
                $tipos[] = [
                    'tipo' => $this->carregarTipoContato(
                        $contexto->contratanteId,
                        $this->texto($finalidade, 'tipoContatoId'),
                    ),
                    'principal' => (bool) ($finalidade['principal'] ?? false),
                ];
            }
        }
        $aplicativos = $modelo?->aplicativos ?? [];
        if (isset($corpo['aplicativosComunicacaoIds']) && is_array($corpo['aplicativosComunicacaoIds'])) {
            $aplicativos = [];
            foreach ($corpo['aplicativosComunicacaoIds'] as $id) {
                if (!is_string($id)) {
                    throw new InvalidArgumentException('Aplicativo de comunicação inválido.');
                }
                $aplicativos[] = $this->carregarAplicativo($contexto->contratanteId, $id);
            }
        }

        return new ContatoCliente(
            isset($corpo['id']) && is_string($corpo['id']) ? $corpo['id'] : ($this->gerarUuid)(),
            $contexto->contratanteId,
            $clienteId,
            $this->texto($corpo, 'meio'),
            $this->texto($corpo, 'valor'),
            $inicio,
            $fim,
            isset($corpo['origem']) && is_string($corpo['origem']) ? $corpo['origem'] : 'api',
            $tipos,
            $aplicativos,
        );
    }

    private function carregarTipoContato(string $contratanteId, string $id): TipoContato
    {
        $linha = $this->carregarCatalogo('tipo_contato', $contratanteId, $id);

        return new TipoContato($linha['id'], $contratanteId, $linha['codigo'], $linha['nome'], $linha['ativo']);
    }

    private function carregarAplicativo(string $contratanteId, string $id): AplicativoComunicacao
    {
        $linha = $this->carregarCatalogo('aplicativo_comunicacao', $contratanteId, $id);

        return new AplicativoComunicacao($linha['id'], $contratanteId, $linha['codigo'], $linha['nome'], $linha['ativo']);
    }

    /** @return array{id: string, codigo: string, nome: string, ativo: bool} */
    private function carregarCatalogo(string $tabela, string $contratanteId, string $id): array
    {
        $comando = $this->pdo->prepare(
            "SELECT id, codigo, nome, ativo FROM {$tabela}
              WHERE contratante_id = :contratante AND id = :id",
        );
        $comando->execute(['contratante' => $contratanteId, 'id' => $id]);
        $linha = $comando->fetch(PDO::FETCH_ASSOC);
        if ($linha === false) {
            throw new InvalidArgumentException('Item de catálogo inválido.');
        }

        return [
            'id' => (string) $linha['id'],
            'codigo' => (string) $linha['codigo'],
            'nome' => (string) $linha['nome'],
            'ativo' => (bool) $linha['ativo'],
        ];
    }

    /** @return array<string, mixed> */
    private function serializar(Cliente $cliente, string $unidade, ?array $conflitos = null): array
    {
        $conflitos ??= $this->clientesComConflito([$cliente], $unidade);
        return [
            'id' => $cliente->id(),
            'nomeAbreviado' => $cliente->nomeAbreviado(),
            'razaoSocial' => $cliente->razaoSocial(),
            'codigoErpPadrao' => $cliente->codigoErpPadrao(),
            'situacaoPadraoId' => $cliente->situacao()->id(),
            'situacaoIntegracao' => isset($conflitos[$cliente->id()]) ? 'conflito' : 'pendente',
            'versao' => $cliente->versao(),
            'unidades' => $this->unidadesSelecionadas($cliente, $unidade),
            'documentos' => array_map(fn (DocumentoCliente $item): array => $this->serializarDocumento($item), $cliente->documentos()),
            'enderecos' => array_map(fn (EnderecoCliente $item): array => $this->serializarEndereco($item), $cliente->enderecos()),
            'contatos' => array_map(fn (ContatoCliente $item): array => $this->serializarContato($item), $cliente->contatos()),
        ];
    }

    /** @param list<Cliente> $pagina @return array<string, true> */
    private function foraDoEscopoOffline(ContextoAcesso $contexto, array $pagina): array
    {
        if ($pagina === []) {
            return [];
        }
        $ids = array_map(static fn (Cliente $cliente): string => $cliente->id(), $pagina);
        $lugares = implode(',', array_fill(0, count($ids), '?'));
        $consulta = $this->pdo->prepare("SELECT r.registro_id FROM registro_sincronizacao r
            WHERE r.contratante_id = ? AND r.entidade = 'cliente' AND r.registro_id IN ($lugares)
            AND (r.excluido OR NOT EXISTS (SELECT 1 FROM escopo_sincronizacao_usuario e
                WHERE e.contratante_id = r.contratante_id AND e.entidade = r.entidade
                AND e.registro_id = r.registro_id AND e.usuario_id = ?))");
        $consulta->execute([$contexto->contratanteId, ...$ids, $contexto->usuarioId]);
        return array_fill_keys($consulta->fetchAll(PDO::FETCH_COLUMN), true);
    }

    /** @return array<string, mixed> */
    private function unidadesSelecionadas(Cliente $cliente, string $selecao): array
    {
        foreach ($cliente->unidades() as $unidade) {
            if (strcasecmp($unidade->unidadeId(), $selecao) === 0) {
                return [$this->serializarUnidade($unidade)];
            }
        }
        return [];
    }

    /** @param list<Cliente> $clientes Página de um único contratante. @return array<string, true> */
    private function clientesComConflito(array $clientes, string $unidade): array
    {
        if ($clientes === []) {
            return [];
        }
        $ids = array_map(static fn (Cliente $cliente): string => $cliente->id(), $clientes);
        $parametros = implode(', ', array_fill(0, count($ids), '?'));
        $consulta = $this->pdo->prepare("SELECT DISTINCT cliente_id FROM conflito_sincronizacao_cliente
            WHERE contratante_id = ? AND unidade_id = ? AND situacao = 'aberto' AND cliente_id IN ($parametros)");
        $consulta->execute([$clientes[0]->contratanteId(), $unidade, ...$ids]);
        return array_fill_keys($consulta->fetchAll(PDO::FETCH_COLUMN), true);
    }

    private function serializarUnidade(ClienteUnidade $unidade): array
    {
        return [
            'unidadeId' => $unidade->unidadeId(),
            'codigoErpExcecao' => $unidade->codigoErpExcecao(),
            'situacaoExcecaoId' => $unidade->situacaoExcecao()?->id(),
        ];
    }

    /** @return array<string, mixed> */
    private function serializarDocumento(DocumentoCliente $documento): array
    {
        return [
            'id' => $documento->id(),
            'tipoDocumentoId' => $documento->tipo()->id(),
            'valor' => $documento->valorPuro(),
            'inicioEm' => $documento->inicioEm()->format(DATE_ATOM),
            'fimEm' => $documento->fimEm()?->format(DATE_ATOM),
            'origem' => $documento->origem(),
        ];
    }

    /** @return array<string, mixed> */
    private function serializarEndereco(EnderecoCliente $endereco): array
    {
        $momento = ($this->agora)();
        return [
            'id' => $endereco->id,
            'paisId' => $endereco->paisId,
            'estadoId' => $endereco->estadoId,
            'cidadeId' => $endereco->cidadeId,
            'bairroId' => $endereco->bairroId,
            'cep' => $endereco->cep,
            'logradouro' => $endereco->logradouro,
            'numero' => $endereco->numero,
            'complemento' => $endereco->complemento,
            'semNumero' => $endereco->semNumero,
            'cepGenerico' => $endereco->cepGenerico,
            'latitude' => $endereco->latitude,
            'longitude' => $endereco->longitude,
            'inicioEm' => $endereco->inicioEm->format(DATE_ATOM),
            'fimEm' => $endereco->fimEm?->format(DATE_ATOM),
            'origem' => $endereco->origem,
            'tipos' => array_map(fn (array $tipo): array => [
                'tipoId' => $tipo['tipoId'], 'padrao' => $endereco->ehPadrao($tipo['tipoId'], $momento),
            ], $endereco->tipos),
        ];
    }

    /** @return array<string, mixed> */
    private function serializarContato(ContatoCliente $contato): array
    {
        $momento = ($this->agora)();
        return [
            'id' => $contato->id,
            'meio' => $contato->meio,
            'valor' => $contato->valor,
            'inicioEm' => $contato->inicioEm->format(DATE_ATOM),
            'fimEm' => $contato->fimEm?->format(DATE_ATOM),
            'origem' => $contato->origem,
            'finalidades' => array_map(static fn (array $vinculo): array => [
                'tipoContatoId' => $vinculo['tipo']->id,
                'principal' => $contato->ehPrincipal($vinculo['tipo']->id, $momento),
            ], $contato->tipos),
            'aplicativosComunicacaoIds' => array_map(
                static fn (AplicativoComunicacao $aplicativo): string => $aplicativo->id,
                $contato->aplicativos,
            ),
        ];
    }
}
