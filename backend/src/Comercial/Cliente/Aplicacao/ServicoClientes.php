<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Aplicacao;

use DateTimeImmutable;
use InvalidArgumentException;
use OutOfBoundsException;
use PDO;
use PDOException;
use Portal\Comercial\Cliente\Dominio\Cliente;
use Portal\Comercial\Cliente\Dominio\ClienteNaoEncontrado;
use Portal\Comercial\Cliente\Dominio\ClienteUnidade;
use Portal\Comercial\Cliente\Dominio\ContatoCliente;
use Portal\Comercial\Cliente\Dominio\DocumentoCliente;
use Portal\Comercial\Cliente\Dominio\EnderecoCliente;
use Portal\Comercial\Cliente\Dominio\FiltroClientes;
use Portal\Comercial\Cliente\Dominio\PreferenciaTemporal;
use Portal\Comercial\Cliente\Dominio\ServicoContatosCliente;
use Portal\Comercial\Cliente\Dominio\ServicoDocumentosCliente;
use Portal\Comercial\Cliente\Dominio\ServicoEnderecosCliente;
use Portal\Comercial\Cliente\Dominio\SituacaoCliente;
use Portal\Comercial\Cliente\Infraestrutura\CatalogoClientesPdo;
use Portal\Comercial\Cliente\Infraestrutura\RepositorioClientesPdo;
use Portal\Core\Confiabilidade\ConflitoVersao;
use Portal\Core\Confiabilidade\MetadadosOperacao;
use Portal\Core\Confiabilidade\RegistradorAuditoriaPdo;
use Portal\Core\Seguranca\AcessoNegado;
use Portal\Core\Seguranca\Autorizador;
use Portal\Core\Seguranca\ContextoAcesso;
use Throwable;

final class ServicoClientes
{
    /** @var array<string, true>|null Verificações efetivas durante uma escrita idempotente. */
    private ?array $permissoesVerificadas = null;

    public function __construct(
        private readonly PDO $pdo,
        private readonly RepositorioClientesPdo $repositorio,
        private readonly Autorizador $autorizador,
        private readonly RegistradorAuditoriaPdo $auditoria,
    ) {
        if (!$this->repositorio->usaConexao($pdo) || !$this->auditoria->usaConexao($pdo)) {
            throw new InvalidArgumentException('Serviço, repositório e auditoria devem usar a mesma conexão PDO.');
        }
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function criar(
        ContextoAcesso $contexto,
        ComandoCriarCliente $comando,
        MetadadosOperacao $metadados,
    ): Cliente {
        $this->exigir($contexto, 'criar', $comando->contratanteId, $comando->unidadeOrigemId);

        return $this->transacionar(function () use ($contexto, $comando, $metadados): Cliente {
            $cliente = Cliente::criar(
                $comando->id,
                $comando->contratanteId,
                $comando->unidadeOrigemId,
                $comando->nomeAbreviado,
                $comando->razaoSocial,
                $comando->situacaoInicial,
            );
            $cliente->alterarCodigoErpPadrao($comando->codigoErpPadrao);
            $this->salvar($cliente);
            $this->auditoria->registrar(
                $contexto,
                'cliente',
                $cliente->id(),
                0,
                $cliente->versao(),
                [],
                $this->dadosAuditoria($cliente),
                $metadados,
            );

            return $cliente;
        });
    }

    public function autorizarConsulta(ContextoAcesso $contexto, string $unidadeId): void
    {
        $this->exigir($contexto, 'consultar', $contexto->contratanteId, $unidadeId);
    }

    /** @return list<Cliente> */
    public function listar(ContextoAcesso $contexto, string $unidadeId, FiltroClientes $filtro): array
    {
        return $this->buscar($contexto, $filtro, $unidadeId);
    }

    public function consultar(ContextoAcesso $contexto, string $clienteId, string $unidadeId): Cliente
    {
        $this->exigir($contexto, 'consultar', $contexto->contratanteId, $unidadeId);

        return $this->repositorio->obter($contexto->contratanteId, $clienteId);
    }

    public function buscar(ContextoAcesso $contexto, FiltroClientes $filtro, string $unidadeId): array
    {
        $this->exigir($contexto, 'consultar', $filtro->contratanteId, $unidadeId);

        return $this->repositorio->buscar($filtro, $unidadeId);
    }

    public function consultarHistorico(ContextoAcesso $contexto, string $clienteId, string $unidadeId,
        ?int $limite = null, int $deslocamento = 0): array
    {
        $this->exigir($contexto, 'consultar_historico', $contexto->contratanteId, $unidadeId);
        $this->repositorio->obter($contexto->contratanteId, $clienteId);

        return $this->auditoria->historico($contexto->contratanteId, 'cliente', $clienteId, $limite, $deslocamento);
    }

    public function manterCatalogo(
        ContextoAcesso $contexto,
        string $unidadeId,
        string $catalogo,
        string $id,
        array $dados,
        MetadadosOperacao $metadados,
        int $versaoEsperada,
    ): array {
        $contratante = $contexto->contratanteId;
        $this->exigir($contexto, 'manter_catalogo', $contratante, $unidadeId);

        return $this->transacionar(function () use ($contexto, $contratante, $catalogo, $id, $dados, $metadados, $versaoEsperada): array {
            $tipo = 'catalogo_cliente/' . $catalogo;
            [$antes, $depois] = (new CatalogoClientesPdo($this->pdo, $this->auditoria))->salvar(
                $contratante, $catalogo, $id, $dados, $versaoEsperada,
            );
            $this->auditoria->registrar($contexto, $tipo, $id, $versaoEsperada, $versaoEsperada + 1, $antes, $depois, $metadados);

            return $depois + ['versao' => $versaoEsperada + 1];
        });
    }

    public function alterar(
        ContextoAcesso $contexto,
        string $clienteId,
        string $unidadeId,
        int $versaoEsperada,
        array $dados,
        MetadadosOperacao $metadados,
    ): Cliente {
        return $this->modificar($contexto, $clienteId, $unidadeId, $versaoEsperada, 'alterar', $metadados,
            fn (Cliente $cliente) => $this->aplicarDadosCadastrais($cliente, $dados));
    }

    /** O cliente HTTP pode reenviar a situação atual junto dos campos cadastrais. */
    public function alterarCadastroESituacao(
        ContextoAcesso $contexto,
        string $clienteId,
        string $unidadeId,
        int $versaoEsperada,
        array $dados,
        SituacaoCliente $situacao,
        MetadadosOperacao $metadados,
    ): Cliente {
        return $this->modificar($contexto, $clienteId, $unidadeId, $versaoEsperada, 'alterar', $metadados,
            function (Cliente $cliente) use ($contexto, $unidadeId, $dados, $situacao): void {
                $mudarSituacao = strcasecmp($cliente->situacao()->id(), $situacao->id()) !== 0;
                if ($mudarSituacao) {
                    $this->exigir($contexto, 'alterar_situacao', $cliente->contratanteId(), $unidadeId);
                }
                $this->aplicarDadosCadastrais($cliente, $dados);
                if ($mudarSituacao) {
                    $cliente->alterarSituacao($situacao);
                }
            });
    }

    private function aplicarDadosCadastrais(Cliente $cliente, array $dados): void
    {
        if (!$dados || array_diff(array_keys($dados), ['nomeAbreviado', 'razaoSocial', 'codigoErpPadrao'])) {
            throw new InvalidArgumentException('Campos de alteração cadastral inválidos.');
        }
        if (array_key_exists('nomeAbreviado', $dados) || array_key_exists('razaoSocial', $dados)) {
            $nome = array_key_exists('nomeAbreviado', $dados) ? $dados['nomeAbreviado'] : $cliente->nomeAbreviado();
            $razao = array_key_exists('razaoSocial', $dados) ? $dados['razaoSocial'] : $cliente->razaoSocial();
            if (!is_string($nome) || !is_string($razao)) {
                throw new InvalidArgumentException('Informe o nome abreviado e a razão social.');
            }
            $cliente->completarDados($nome, $razao);
        }
        if (array_key_exists('codigoErpPadrao', $dados)) {
            if ($dados['codigoErpPadrao'] !== null && !is_string($dados['codigoErpPadrao'])) {
                throw new InvalidArgumentException('O código ERP deve ser texto ou nulo.');
            }
            $cliente->alterarCodigoErpPadrao($dados['codigoErpPadrao']);
        }
    }

    public function habilitarUnidade(
        ContextoAcesso $contexto,
        string $clienteId,
        int $versaoEsperada,
        ClienteUnidade $vinculo,
        MetadadosOperacao $metadados,
    ): Cliente {
        $destino = $vinculo->unidadeId();
        return $this->modificar($contexto, $clienteId, $destino, $versaoEsperada, 'alterar', $metadados,
            function (Cliente $cliente) use ($contexto, $vinculo, $destino): void {
                $this->exigirTitular($cliente, $vinculo->contratanteId(), $vinculo->clienteId());
                $anterior = null;
                foreach ($cliente->unidades() as $unidade) {
                    if (strcasecmp($unidade->unidadeId(), $destino) === 0) {
                        $anterior = $unidade->situacaoExcecao()?->id();
                        break;
                    }
                }
                if ($anterior !== $vinculo->situacaoExcecao()?->id()) {
                    $this->exigir($contexto, 'alterar_situacao', $cliente->contratanteId(), $destino);
                }
                $cliente->habilitarUnidade($vinculo);
            });
    }

    public function alterarSituacao(
        ContextoAcesso $contexto,
        string $clienteId,
        string $unidadeId,
        int $versaoEsperada,
        SituacaoCliente $situacao,
        MetadadosOperacao $metadados,
    ): Cliente {
        return $this->modificar($contexto, $clienteId, $unidadeId, $versaoEsperada, 'alterar_situacao', $metadados,
            static fn (Cliente $cliente) => $cliente->alterarSituacao($situacao));
    }

    public function adicionarDocumento(
        ContextoAcesso $contexto,
        string $clienteId,
        string $unidadeId,
        int $versaoEsperada,
        DocumentoCliente $documento,
        MetadadosOperacao $metadados,
    ): Cliente {
        return $this->modificar($contexto, $clienteId, $unidadeId, $versaoEsperada, 'alterar', $metadados,
            function (Cliente $cliente) use ($documento): void {
                $this->exigirTitular($cliente, $documento->contratanteId(), $documento->clienteId());
                $cliente->adicionarDocumento($documento);
            });
    }

    public function corrigirDocumento(
        ContextoAcesso $contexto,
        string $clienteId,
        string $unidadeId,
        int $versaoEsperada,
        string $registroId,
        string $valor,
        MetadadosOperacao $metadados,
    ): Cliente {
        return $this->modificar($contexto, $clienteId, $unidadeId, $versaoEsperada, 'alterar', $metadados,
            static function (Cliente $cliente) use ($registroId, $valor): void {
                $corrigido = (new ServicoDocumentosCliente())->corrigir($cliente->documento($registroId), $valor);
                $cliente->atualizarDocumento($corrigido);
            });
    }

    /** Prepara valores herdados de uma substituição. A gravação confere novamente a versão. */
    public function consultarParaSubstituicao(
        ContextoAcesso $contexto, string $clienteId, string $unidadeId, int $versaoEsperada,
    ): Cliente {
        $this->exigir($contexto, 'alterar', $contexto->contratanteId, $unidadeId);
        $cliente = $this->repositorio->obter($contexto->contratanteId, $clienteId);
        if ($cliente->versao() !== $versaoEsperada) {
            throw new ConflitoVersao('A versão informada para o Cliente está desatualizada.');
        }
        return $cliente;
    }

    public function substituirDocumento(
        ContextoAcesso $contexto,
        string $clienteId,
        string $unidadeId,
        int $versaoEsperada,
        string $registroId,
        DocumentoCliente $novo,
        MetadadosOperacao $metadados,
    ): Cliente {
        return $this->modificar($contexto, $clienteId, $unidadeId, $versaoEsperada, 'alterar', $metadados,
            function (Cliente $cliente) use ($registroId, $novo): void {
                $this->exigirTitular($cliente, $novo->contratanteId(), $novo->clienteId());
                [$encerrado, $substituto] = (new ServicoDocumentosCliente())->substituir($cliente->documento($registroId), $novo);
                $cliente->atualizarDocumento($encerrado);
                $cliente->adicionarDocumento($substituto);
            });
    }

    public function adicionarEndereco(
        ContextoAcesso $contexto,
        string $clienteId,
        string $unidadeId,
        int $versaoEsperada,
        EnderecoCliente $endereco,
        MetadadosOperacao $metadados,
    ): Cliente {
        return $this->modificar($contexto, $clienteId, $unidadeId, $versaoEsperada, 'alterar', $metadados,
            function (Cliente $cliente) use ($endereco): void {
                $this->exigirTitular($cliente, $endereco->contratanteId, $endereco->clienteId);
                $cliente->adicionarEndereco($endereco);
            });
    }

    public function corrigirEndereco(
        ContextoAcesso $contexto,
        string $clienteId,
        string $unidadeId,
        int $versaoEsperada,
        string $registroId,
        array $dados,
        MetadadosOperacao $metadados,
    ): Cliente {
        return $this->modificar($contexto, $clienteId, $unidadeId, $versaoEsperada, 'alterar', $metadados,
            static function (Cliente $cliente) use ($registroId, $dados): void {
                $registro = $cliente->endereco($registroId);
                $corrigido = (new ServicoEnderecosCliente())->corrigir($registro, PreferenciaTemporal::preservarNaCorrecao($registro, $dados));
                $cliente->atualizarEndereco($corrigido);
            });
    }

    public function substituirEndereco(
        ContextoAcesso $contexto,
        string $clienteId,
        string $unidadeId,
        int $versaoEsperada,
        string $registroId,
        EnderecoCliente $novo,
        MetadadosOperacao $metadados,
    ): Cliente {
        return $this->modificar($contexto, $clienteId, $unidadeId, $versaoEsperada, 'alterar', $metadados,
            function (Cliente $cliente) use ($registroId, $novo): void {
                $this->exigirTitular($cliente, $novo->contratanteId, $novo->clienteId);
                [$encerrado, $substituto] = (new ServicoEnderecosCliente())->substituir($cliente->endereco($registroId), $novo);
                $cliente->atualizarEndereco($encerrado);
                $cliente->adicionarEndereco($substituto);
            });
    }

    public function adicionarContato(
        ContextoAcesso $contexto,
        string $clienteId,
        string $unidadeId,
        int $versaoEsperada,
        ContatoCliente $contato,
        MetadadosOperacao $metadados,
    ): Cliente {
        return $this->modificar($contexto, $clienteId, $unidadeId, $versaoEsperada, 'alterar', $metadados,
            function (Cliente $cliente) use ($contato): void {
                $this->exigirTitular($cliente, $contato->contratanteId, $contato->clienteId);
                $cliente->adicionarContato($contato);
            });
    }

    public function corrigirContato(
        ContextoAcesso $contexto,
        string $clienteId,
        string $unidadeId,
        int $versaoEsperada,
        string $registroId,
        array $dados,
        MetadadosOperacao $metadados,
    ): Cliente {
        return $this->modificar($contexto, $clienteId, $unidadeId, $versaoEsperada, 'alterar', $metadados,
            static function (Cliente $cliente) use ($registroId, $dados): void {
                $registro = $cliente->contato($registroId);
                $corrigido = (new ServicoContatosCliente())->corrigir($registro, PreferenciaTemporal::preservarNaCorrecao($registro, $dados));
                $cliente->atualizarContato($corrigido);
            });
    }

    public function substituirContato(
        ContextoAcesso $contexto,
        string $clienteId,
        string $unidadeId,
        int $versaoEsperada,
        string $registroId,
        ContatoCliente $novo,
        MetadadosOperacao $metadados,
    ): Cliente {
        return $this->modificar($contexto, $clienteId, $unidadeId, $versaoEsperada, 'alterar', $metadados,
            function (Cliente $cliente) use ($registroId, $novo): void {
                $this->exigirTitular($cliente, $novo->contratanteId, $novo->clienteId);
                [$encerrado, $substituto] = (new ServicoContatosCliente())->substituir($cliente->contato($registroId), $novo);
                $cliente->atualizarContato($encerrado);
                $cliente->adicionarContato($substituto);
            });
    }

    public function definirContatoPrincipal(
        ContextoAcesso $contexto,
        string $clienteId,
        string $unidadeId,
        int $versaoEsperada,
        string $contatoId,
        string $tipoId,
        MetadadosOperacao $metadados,
        ?DateTimeImmutable $momento = null,
    ): Cliente {
        $momento ??= new DateTimeImmutable();
        return $this->modificar($contexto, $clienteId, $unidadeId, $versaoEsperada, 'alterar', $metadados,
            static function (Cliente $cliente) use ($contatoId, $tipoId, $momento): void {
                $escolhido = $cliente->contato($contatoId);
                $contatos = (new ServicoContatosCliente())->definirPrincipal($cliente->contatos(), $escolhido->id, $tipoId, $momento);
                foreach ($contatos as $contato) {
                    $cliente->atualizarContato($contato);
                }
            });
    }

    public function definirEnderecoPadrao(
        ContextoAcesso $contexto,
        string $clienteId,
        string $unidadeId,
        int $versaoEsperada,
        string $enderecoId,
        string $tipoId,
        MetadadosOperacao $metadados,
        ?DateTimeImmutable $momento = null,
    ): Cliente {
        $momento ??= new DateTimeImmutable();
        return $this->modificar($contexto, $clienteId, $unidadeId, $versaoEsperada, 'alterar', $metadados,
            static function (Cliente $cliente) use ($enderecoId, $tipoId, $momento): void {
                $vinculos = [];
                foreach ($cliente->enderecos() as $endereco) {
                    if (!$endereco->vigenteEm($momento)) {
                        continue;
                    }
                    foreach ($endereco->tipos as $tipo) {
                        $vinculos[] = $tipo + ['contratanteId' => $endereco->contratanteId,
                            'clienteId' => $endereco->clienteId, 'enderecoId' => $endereco->id];
                    }
                }
                $ate = PreferenciaTemporal::fimDaEscolha($cliente->enderecos(), $tipoId, $momento, $cliente->endereco($enderecoId)->fimEm);
                foreach ((new ServicoEnderecosCliente())->definirPadrao($vinculos, $enderecoId, $tipoId) as $vinculo) {
                    if (strcasecmp($vinculo['tipoId'], $tipoId) === 0) {
                        $endereco = $cliente->endereco($vinculo['enderecoId']);
                        $cliente->atualizarEndereco($endereco->comPadrao($tipoId, $vinculo['padrao'], $momento, $ate));
                    }
                }
            });
    }

    /** Registra inclusive as permissões condicionais de mudanças de situação. */
    public function executarRegistrandoPermissoes(callable $escrever): array
    {
        $anteriores = $this->permissoesVerificadas;
        $this->permissoesVerificadas = [];
        try {
            $resposta = $escrever();
            return [$resposta, array_keys($this->permissoesVerificadas)];
        } finally {
            $this->permissoesVerificadas = $anteriores;
        }
    }

    public function revalidarPermissoes(ContextoAcesso $contexto, string $unidade, array $operacoes): void
    {
        foreach ($operacoes as $operacao) {
            $this->exigir($contexto, $operacao, $contexto->contratanteId, $unidade);
        }
    }

    private function exigir(ContextoAcesso $contexto, string $operacao, string $contratante, string $unidade): void
    {
        $this->autorizador->exigir($contexto, 'cliente', $operacao, $contratante, $unidade);
        $consulta = $this->pdo->prepare('SELECT 1 FROM unidade_organizacional WHERE contratante_id = ? AND id = ?');
        $consulta->execute([$contratante, $unidade]);
        if (!$consulta->fetchColumn()) {
            throw new AcessoNegado('Operação não autorizada.');
        }
        if ($this->permissoesVerificadas !== null) {
            $this->permissoesVerificadas[$operacao] = true;
        }
    }

    private function exigirTitular(Cliente $cliente, string $contratante, string $titular): void
    {
        if (strcasecmp($cliente->id(), $titular) !== 0 || strcasecmp($cliente->contratanteId(), $contratante) !== 0) {
            throw new AcessoNegado('Operação não autorizada.');
        }
    }

    private function salvar(Cliente $cliente): void
    {
        try {
            $this->repositorio->salvar($cliente);
        } catch (PDOException $erro) {
            // As referências do agregado são compostas pelo contratante e pelo identificador.
            if ($erro->getCode() === '23503') {
                throw new AcessoNegado('Operação não autorizada.');
            }
            throw $erro;
        }
    }

    private function modificar(
        ContextoAcesso $contexto,
        string $clienteId,
        string $unidadeId,
        int $versaoEsperada,
        string $operacao,
        MetadadosOperacao $metadados,
        callable $alteracao,
    ): Cliente {
        $this->exigir($contexto, $operacao, $contexto->contratanteId, $unidadeId);

        return $this->transacionar(function () use ($contexto, $clienteId, $versaoEsperada, $metadados, $alteracao): Cliente {
            $cliente = $this->repositorio->obter($contexto->contratanteId, $clienteId);
            if ($cliente->versao() !== $versaoEsperada) {
                throw new ConflitoVersao('A versão informada para o Cliente está desatualizada.');
            }
            $antes = $this->dadosAuditoria($cliente);
            try {
                $alteracao($cliente);
            } catch (OutOfBoundsException) {
                throw new ClienteNaoEncontrado('Operação não autorizada.');
            }
            $this->salvar($cliente);
            $this->auditoria->registrar($contexto, 'cliente', $clienteId, $versaoEsperada, $cliente->versao(),
                $antes, $this->dadosAuditoria($cliente), $metadados);

            return $cliente;
        });
    }

    /** @return array<string, mixed> */
    private function dadosAuditoria(Cliente $cliente): array
    {
        $unidades = array_map(static fn (ClienteUnidade $unidade): array => [
            'unidadeId' => $unidade->unidadeId(),
            'codigoErpExcecao' => $unidade->codigoErpExcecao(),
            'situacaoExcecaoId' => $unidade->situacaoExcecao()?->id(),
        ], $cliente->unidades());
        $documentos = array_map(static fn (DocumentoCliente $documento): array => [
            'id' => $documento->id(),
            'tipoId' => $documento->tipo()->id(),
            'valor' => $documento->valorPuro(),
            'inicioEm' => $documento->inicioEm()->format('Y-m-d\TH:i:s.uP'),
            'fimEm' => $documento->fimEm()?->format('Y-m-d\TH:i:s.uP'),
            'origem' => $documento->origem(),
        ], $cliente->documentos());
        $enderecos = array_map(static fn (EnderecoCliente $endereco): array => [
            'id' => $endereco->id,
            'paisId' => $endereco->paisId,
            'estadoId' => $endereco->estadoId,
            'cidadeId' => $endereco->cidadeId,
            'bairroId' => $endereco->bairroId,
            'cep' => $endereco->cep,
            'logradouro' => $endereco->logradouro,
            'tipos' => array_map(static fn (array $tipo): array => [
                'tipoId' => $tipo['tipoId'],
                'padrao' => $tipo['padrao'],
                'periodosPreferencia' => $endereco->periodosPreferencia($tipo['tipoId']),
            ], $endereco->tipos),
            'numero' => $endereco->numero,
            'complemento' => $endereco->complemento,
            'semNumero' => $endereco->semNumero,
            'cepGenerico' => $endereco->cepGenerico,
            'latitude' => $endereco->latitude,
            'longitude' => $endereco->longitude,
            'inicioEm' => $endereco->inicioEm->format('Y-m-d\TH:i:s.uP'),
            'fimEm' => $endereco->fimEm?->format('Y-m-d\TH:i:s.uP'),
            'origem' => $endereco->origem,
        ], $cliente->enderecos());
        $contatos = array_map(static fn (ContatoCliente $contato): array => [
            'id' => $contato->id,
            'meio' => $contato->meio,
            'valor' => $contato->valor,
            'inicioEm' => $contato->inicioEm->format('Y-m-d\TH:i:s.uP'),
            'fimEm' => $contato->fimEm?->format('Y-m-d\TH:i:s.uP'),
            'origem' => $contato->origem,
            'tipos' => array_map(static fn (array $vinculo): array => [
                'tipoId' => $vinculo['tipo']->id,
                'principal' => $vinculo['principal'],
                'periodosPreferencia' => $contato->periodosPreferencia($vinculo['tipo']->id),
            ], $contato->tipos),
            'aplicativos' => array_map(static fn ($aplicativo): string => $aplicativo->id, $contato->aplicativos),
        ], $cliente->contatos());

        return [
            'id' => $cliente->id(),
            'contratanteId' => $cliente->contratanteId(),
            'nomeAbreviado' => $cliente->nomeAbreviado(),
            'razaoSocial' => $cliente->razaoSocial(),
            'codigoErpPadrao' => $cliente->codigoErpPadrao(),
            'situacao' => [
                'id' => $cliente->situacao()->id(),
                'codigo' => $cliente->situacao()->codigo(),
                'comportamento' => $cliente->situacao()->comportamento(),
            ],
            'versao' => $cliente->versao(),
            'unidades' => $unidades,
            'documentos' => $documentos,
            'enderecos' => $enderecos,
            'contatos' => $contatos,
        ];
    }

    private function transacionar(callable $acao): mixed
    {
        $externa = $this->pdo->inTransaction();
        if ($externa) {
            $this->pdo->exec('SAVEPOINT servico_clientes');
        } else {
            $this->pdo->beginTransaction();
        }

        try {
            $resultado = $acao();
            if ($externa) {
                $this->pdo->exec('RELEASE SAVEPOINT servico_clientes');
            } else {
                $this->pdo->commit();
            }

            return $resultado;
        } catch (Throwable $erro) {
            if ($externa) {
                $this->pdo->exec('ROLLBACK TO SAVEPOINT servico_clientes');
                $this->pdo->exec('RELEASE SAVEPOINT servico_clientes');
            } elseif ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $erro;
        }
    }
}
