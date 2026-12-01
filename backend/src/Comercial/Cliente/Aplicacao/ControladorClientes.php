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
use Portal\Comercial\Cliente\Dominio\ContatoCliente;
use Portal\Comercial\Cliente\Dominio\DadosClienteIncompletos;
use Portal\Comercial\Cliente\Dominio\DocumentoCliente;
use Portal\Comercial\Cliente\Dominio\EnderecoCliente;
use Portal\Comercial\Cliente\Dominio\FiltroClientes;
use Portal\Comercial\Cliente\Dominio\ServicoContatosCliente;
use Portal\Comercial\Cliente\Dominio\ServicoDocumentosCliente;
use Portal\Comercial\Cliente\Dominio\ServicoEnderecosCliente;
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
     * @param array<string, mixed> $corpo
     */
    public function rotear(
        string $metodo,
        string $caminho,
        array $cabecalhos,
        array $consulta,
        array $corpo,
        string $correlacao,
    ): RespostaCliente {
        $metodo = strtoupper($metodo);
        $caminho = '/' . trim($caminho, '/');

        try {
            if (preg_match('#^/api/clientes/catalogos/([a-z0-9-]+)$#', $caminho, $partes) === 1) {
                return $metodo === 'GET'
                    ? $this->listarCatalogo($partes[1], $cabecalhos, $consulta, $correlacao)
                    : $this->metodoNaoPermitido($correlacao);
            }

            if ($caminho === '/api/clientes') {
                return match ($metodo) {
                    'GET' => $this->listar($cabecalhos, $consulta, $correlacao),
                    'POST' => $this->criar($cabecalhos, $corpo, $correlacao),
                    default => $this->metodoNaoPermitido($correlacao),
                };
            }

            $uuid = '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[1-8][0-9a-fA-F]{3}-[89abAB][0-9a-fA-F]{3}-[0-9a-fA-F]{12}';
            if (preg_match("#^/api/clientes/({$uuid})$#", $caminho, $partes) === 1) {
                return match ($metodo) {
                    'GET' => $this->consultar($partes[1], $cabecalhos, $consulta, $correlacao),
                    'PATCH' => $this->alterar($partes[1], $cabecalhos, $corpo, $correlacao),
                    default => $this->metodoNaoPermitido($correlacao),
                };
            }

            if (preg_match("#^/api/clientes/({$uuid})/(unidades|documentos|enderecos|contatos)$#", $caminho, $partes) === 1) {
                if ($metodo === 'GET') {
                    return $this->listarFilhos($partes[1], $partes[2], $cabecalhos, $consulta, $correlacao);
                }
                if ($metodo === 'POST') {
                    return match ($partes[2]) {
                        'documentos' => $this->adicionarDocumento($partes[1], $cabecalhos, $corpo, $correlacao),
                        'enderecos' => $this->adicionarEndereco($partes[1], $cabecalhos, $corpo, $correlacao),
                        'contatos' => $this->adicionarContato($partes[1], $cabecalhos, $corpo, $correlacao),
                        default => $this->metodoNaoPermitido($correlacao),
                    };
                }

                return $this->metodoNaoPermitido($correlacao);
            }

            if (preg_match("#^/api/clientes/({$uuid})/(documentos|enderecos|contatos)/({$uuid})$#", $caminho, $partes) === 1) {
                return $metodo === 'PATCH'
                    ? $this->corrigir($partes[1], $partes[2], $partes[3], $cabecalhos, $corpo, $correlacao)
                    : $this->metodoNaoPermitido($correlacao);
            }

            if (preg_match("#^/api/clientes/({$uuid})/(documentos|enderecos|contatos)/({$uuid})/substituicoes$#", $caminho, $partes) === 1) {
                return $metodo === 'POST'
                    ? $this->substituir($partes[1], $partes[2], $partes[3], $cabecalhos, $corpo, $correlacao)
                    : $this->metodoNaoPermitido($correlacao);
            }

            return RespostaCliente::erro(404, 'nao_encontrado', 'Rota não encontrada.', $correlacao);
        } catch (TokenInvalido) {
            return RespostaCliente::erro(401, 'autenticacao_necessaria', 'Token de acesso ausente ou inválido.', $correlacao);
        } catch (AcessoNegado) {
            return RespostaCliente::erro(403, 'acesso_negado', 'Operação não autorizada.', $correlacao);
        } catch (ConflitoVersao $erro) {
            return RespostaCliente::erro(409, 'conflito_versao', $erro->getMessage(), $correlacao);
        } catch (DadosClienteIncompletos $erro) {
            return RespostaCliente::erro(422, 'dados_incompletos', $erro->getMessage(), $correlacao);
        } catch (PDOException $erro) {
            if (in_array($erro->getCode(), ['23505', '23P01'], true)) {
                return RespostaCliente::erro(409, 'conflito_dados', 'O cadastro conflita com o estado atual.', $correlacao);
            }
            return RespostaCliente::erro(422, 'dados_invalidos', 'Os dados informados não puderam ser persistidos.', $correlacao);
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
        $unidadeId = $this->unidade($consulta, $cabecalhos);
        $limite = $this->inteiro($consulta['limite'] ?? 50, 'limite');
        $deslocamento = $this->inteiro($consulta['deslocamento'] ?? 0, 'deslocamento');
        $texto = isset($consulta['texto']) && is_string($consulta['texto']) ? $consulta['texto'] : null;
        $situacaoId = isset($consulta['situacaoId']) && is_string($consulta['situacaoId']) ? $consulta['situacaoId'] : null;
        $clientes = $this->servico->listar(
            $contexto,
            $unidadeId,
            new FiltroClientes($contexto->contratanteId, $texto, $situacaoId, $limite, $deslocamento),
        );

        return RespostaCliente::sucesso(200, [
            'itens' => array_map(fn (Cliente $cliente): array => $this->serializar($cliente), $clientes),
            'limite' => $limite,
            'deslocamento' => $deslocamento,
        ], $correlacao);
    }

    /** @param array<string, string|string[]> $cabecalhos @param array<string, mixed> $consulta */
    public function consultar(string $clienteId, array $cabecalhos, array $consulta, string $correlacao): RespostaCliente
    {
        $contexto = $this->extrator->extrair($cabecalhos);
        $cliente = $this->servico->consultar($contexto, $clienteId, $this->unidade($consulta, $cabecalhos));

        return RespostaCliente::sucesso(200, $this->serializar($cliente), $correlacao, $cliente->versao());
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

        return RespostaCliente::sucesso(201, $this->serializar($cliente), $correlacao, $cliente->versao());
    }

    /** @param array<string, string|string[]> $cabecalhos @param array<string, mixed> $corpo */
    public function alterar(string $clienteId, array $cabecalhos, array $corpo, string $correlacao): RespostaCliente
    {
        $contexto = $this->extrator->extrair($cabecalhos);
        $situacao = isset($corpo['situacaoPadraoId']) && is_string($corpo['situacaoPadraoId'])
            ? $this->carregarSituacao($contexto->contratanteId, $corpo['situacaoPadraoId'])
            : null;
        $cliente = $this->servico->alterar(
            $contexto,
            $clienteId,
            $this->unidade($corpo, $cabecalhos),
            $this->inteiro($corpo['versao'] ?? null, 'versao'),
            function (Cliente $cliente) use ($corpo, $situacao): void {
                if (array_key_exists('nomeAbreviado', $corpo) || array_key_exists('razaoSocial', $corpo)) {
                    $cliente->completarDados(
                        array_key_exists('nomeAbreviado', $corpo)
                            ? $this->texto($corpo, 'nomeAbreviado')
                            : ($cliente->nomeAbreviado() ?? ''),
                        array_key_exists('razaoSocial', $corpo)
                            ? $this->texto($corpo, 'razaoSocial')
                            : ($cliente->razaoSocial() ?? ''),
                    );
                }
                if (array_key_exists('codigoErpPadrao', $corpo)) {
                    $cliente->alterarCodigoErpPadrao($this->textoOpcional($corpo['codigoErpPadrao'], 'codigoErpPadrao'));
                }
                if ($situacao !== null) {
                    $cliente->alterarSituacao($situacao);
                }
            },
            $this->metadados($cabecalhos, $correlacao),
        );

        return RespostaCliente::sucesso(200, $this->serializar($cliente), $correlacao, $cliente->versao());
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
        $cliente = $this->servico->consultar($contexto, $clienteId, $this->unidade($consulta, $cabecalhos));
        $itens = match ($colecao) {
            'unidades' => array_map(fn ($item): array => $this->serializarUnidade($item), $cliente->unidades()),
            'documentos' => array_map(fn (DocumentoCliente $item): array => $this->serializarDocumento($item), $cliente->documentos()),
            'enderecos' => array_map(fn (EnderecoCliente $item): array => $this->serializarEndereco($item), $cliente->enderecos()),
            'contatos' => array_map(fn (ContatoCliente $item): array => $this->serializarContato($item), $cliente->contatos()),
            default => throw new InvalidArgumentException('Coleção de Cliente inválida.'),
        };

        return RespostaCliente::sucesso(200, [
            'itens' => $itens,
            'versao' => $cliente->versao(),
            'situacaoIntegracao' => 'sincronizado',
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
            $this->unidade($corpo, $cabecalhos),
            $this->inteiro($corpo['versao'] ?? null, 'versao'),
            $this->novoDocumento($contexto, $clienteId, $corpo),
            $this->metadados($cabecalhos, $correlacao),
        );

        return RespostaCliente::sucesso(201, $this->serializar($cliente), $correlacao, $cliente->versao());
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
            $this->unidade($corpo, $cabecalhos),
            $this->inteiro($corpo['versao'] ?? null, 'versao'),
            $this->novoEndereco($contexto, $clienteId, $corpo),
            $this->metadados($cabecalhos, $correlacao),
        );

        return RespostaCliente::sucesso(201, $this->serializar($cliente), $correlacao, $cliente->versao());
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
            $this->unidade($corpo, $cabecalhos),
            $this->inteiro($corpo['versao'] ?? null, 'versao'),
            $this->novoContato($contexto, $clienteId, $corpo),
            $this->metadados($cabecalhos, $correlacao),
        );

        return RespostaCliente::sucesso(201, $this->serializar($cliente), $correlacao, $cliente->versao());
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
        $cliente = $this->servico->alterar(
            $contexto,
            $clienteId,
            $this->unidade($corpo, $cabecalhos),
            $this->inteiro($corpo['versao'] ?? null, 'versao'),
            function (Cliente $cliente) use ($colecao, $registroId, $corpo): void {
                if ($colecao === 'documentos') {
                    $documento = $this->encontrarDocumento($cliente, $registroId);
                    $cliente->atualizarDocumento($documento->comValor($this->texto($corpo, 'valor')));
                    return;
                }
                if ($colecao === 'enderecos') {
                    $endereco = $this->encontrarEndereco($cliente, $registroId);
                    $campos = array_flip([
                        'paisId', 'estadoId', 'cidadeId', 'bairroId', 'cep', 'logradouro', 'numero',
                        'complemento', 'semNumero', 'cepGenerico', 'latitude', 'longitude', 'origem',
                    ]);
                    $cliente->atualizarEndereco($endereco->corrigir(array_intersect_key($corpo, $campos)));
                    return;
                }
                $contato = $this->encontrarContato($cliente, $registroId);
                $cliente->atualizarContato(
                    $contato->corrigir(array_intersect_key($corpo, array_flip(['meio', 'valor', 'origem']))),
                );
            },
            $this->metadados($cabecalhos, $correlacao),
        );

        return RespostaCliente::sucesso(200, $this->serializar($cliente), $correlacao, $cliente->versao());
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
        $cliente = $this->servico->alterar(
            $contexto,
            $clienteId,
            $this->unidade($corpo, $cabecalhos),
            $this->inteiro($corpo['versao'] ?? null, 'versao'),
            function (Cliente $cliente) use ($contexto, $clienteId, $colecao, $registroId, $corpo): void {
                if ($colecao === 'documentos') {
                    $anterior = $this->encontrarDocumento($cliente, $registroId);
                    $novo = $this->novoDocumento(
                        $contexto,
                        $clienteId,
                        $corpo + ['tipoDocumentoId' => $anterior->tipo()->id()],
                    );
                    [$encerrado, $sucessor] = (new ServicoDocumentosCliente())->substituir($anterior, $novo);
                    $cliente->atualizarDocumento($encerrado);
                    $cliente->adicionarDocumento($sucessor);
                    return;
                }
                if ($colecao === 'enderecos') {
                    $anterior = $this->encontrarEndereco($cliente, $registroId);
                    [$encerrado, $sucessor] = (new ServicoEnderecosCliente())->substituir(
                        $anterior,
                        $this->novoEndereco($contexto, $clienteId, $corpo),
                    );
                    $cliente->atualizarEndereco($encerrado);
                    $cliente->adicionarEndereco($sucessor);
                    return;
                }
                $anterior = $this->encontrarContato($cliente, $registroId);
                [$encerrado, $sucessor] = (new ServicoContatosCliente())->substituir(
                    $anterior,
                    $this->novoContato($contexto, $clienteId, $corpo, $anterior),
                );
                $cliente->atualizarContato($encerrado);
                $cliente->adicionarContato($sucessor);
            },
            $this->metadados($cabecalhos, $correlacao),
        );

        return RespostaCliente::sucesso(201, $this->serializar($cliente), $correlacao, $cliente->versao());
    }

    /** @param array<string, string|string[]> $cabecalhos @param array<string, mixed> $consulta */
    public function listarCatalogo(
        string $catalogo,
        array $cabecalhos,
        array $consulta,
        string $correlacao,
    ): RespostaCliente {
        $contexto = $this->extrator->extrair($cabecalhos);
        $this->servico->autorizarConsulta($contexto, $this->unidade($consulta, $cabecalhos));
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
            "SELECT id, nome, {$codigoSql} AS codigo FROM {$tabela}
              WHERE contratante_id = :contratante AND ativo ORDER BY lower(nome), id",
        );
        $comando->execute(['contratante' => $contexto->contratanteId]);
        $itens = array_map(static fn (array $linha): array => [
            'id' => (string) $linha['id'],
            'nome' => (string) $linha['nome'],
            'codigo' => $linha['codigo'] === null ? null : (string) $linha['codigo'],
        ], $comando->fetchAll(PDO::FETCH_ASSOC));

        return RespostaCliente::sucesso(200, ['itens' => $itens], $correlacao);
    }

    private function metodoNaoPermitido(string $correlacao): RespostaCliente
    {
        return RespostaCliente::erro(405, 'metodo_nao_permitido', 'Método não permitido para a rota.', $correlacao);
    }

    /** @param array<string, mixed> $dados @param array<string, string|string[]> $cabecalhos */
    private function unidade(array $dados, array $cabecalhos): string
    {
        if (isset($dados['unidadeId']) && is_string($dados['unidadeId'])) {
            return $dados['unidadeId'];
        }
        $valor = $this->cabecalho($cabecalhos, 'X-Unidade-Id');
        if ($valor === null || trim($valor) === '') {
            throw new InvalidArgumentException('Unidade é obrigatória.');
        }

        return $valor;
    }

    /** @param array<string, string|string[]> $cabecalhos */
    private function metadados(array $cabecalhos, string $correlacao): MetadadosOperacao
    {
        $ip = $this->cabecalho($cabecalhos, 'X-Forwarded-For') ?? $this->cabecalho($cabecalhos, 'X-IP');
        if ($ip !== null && str_contains($ip, ',')) {
            $ip = trim(explode(',', $ip)[0]);
        }

        return new MetadadosOperacao(
            'administracao-clientes',
            $correlacao,
            $this->cabecalho($cabecalhos, 'X-Origem') ?? 'api',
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
        );
    }

    /** @param array<string, mixed> $corpo */
    private function novoContato(
        ContextoAcesso $contexto,
        string $clienteId,
        array $corpo,
        ?ContatoCliente $modelo = null,
    ): ContatoCliente {
        $tipos = $modelo?->tipos ?? [];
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
            isset($corpo['inicioEm']) && is_string($corpo['inicioEm'])
                ? new DateTimeImmutable($corpo['inicioEm'])
                : ($this->agora)(),
            isset($corpo['fimEm']) && is_string($corpo['fimEm']) ? new DateTimeImmutable($corpo['fimEm']) : null,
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

    private function encontrarDocumento(Cliente $cliente, string $id): DocumentoCliente
    {
        foreach ($cliente->documentos() as $registro) {
            if (strcasecmp($registro->id(), $id) === 0) {
                return $registro;
            }
        }
        throw new InvalidArgumentException('Documento não pertence ao Cliente.');
    }

    private function encontrarEndereco(Cliente $cliente, string $id): EnderecoCliente
    {
        foreach ($cliente->enderecos() as $registro) {
            if (strcasecmp($registro->id, $id) === 0) {
                return $registro;
            }
        }
        throw new InvalidArgumentException('Endereço não pertence ao Cliente.');
    }

    private function encontrarContato(Cliente $cliente, string $id): ContatoCliente
    {
        foreach ($cliente->contatos() as $registro) {
            if (strcasecmp($registro->id, $id) === 0) {
                return $registro;
            }
        }
        throw new InvalidArgumentException('Contato não pertence ao Cliente.');
    }

    /** @return array<string, mixed> */
    private function serializar(Cliente $cliente): array
    {
        return [
            'id' => $cliente->id(),
            'nomeAbreviado' => $cliente->nomeAbreviado(),
            'razaoSocial' => $cliente->razaoSocial(),
            'codigoErpPadrao' => $cliente->codigoErpPadrao(),
            'situacaoPadraoId' => $cliente->situacao()->id(),
            'versao' => $cliente->versao(),
            'situacaoIntegracao' => 'sincronizado',
            'unidades' => array_map(fn ($item): array => $this->serializarUnidade($item), $cliente->unidades()),
            'documentos' => array_map(fn (DocumentoCliente $item): array => $this->serializarDocumento($item), $cliente->documentos()),
            'enderecos' => array_map(fn (EnderecoCliente $item): array => $this->serializarEndereco($item), $cliente->enderecos()),
            'contatos' => array_map(fn (ContatoCliente $item): array => $this->serializarContato($item), $cliente->contatos()),
        ];
    }

    /** @return array<string, mixed> */
    private function serializarUnidade($unidade): array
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
        ];
    }

    /** @return array<string, mixed> */
    private function serializarContato(ContatoCliente $contato): array
    {
        return [
            'id' => $contato->id,
            'meio' => $contato->meio,
            'valor' => $contato->valor,
            'inicioEm' => $contato->inicioEm->format(DATE_ATOM),
            'fimEm' => $contato->fimEm?->format(DATE_ATOM),
            'origem' => $contato->origem,
            'finalidades' => array_map(static fn (array $vinculo): array => [
                'tipoContatoId' => $vinculo['tipo']->id,
                'principal' => $vinculo['principal'],
            ], $contato->tipos),
            'aplicativosComunicacaoIds' => array_map(
                static fn (AplicativoComunicacao $aplicativo): string => $aplicativo->id,
                $contato->aplicativos,
            ),
        ];
    }
}
