<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Aplicacao;

use PDO;
use Portal\Comercial\Cliente\Dominio\Cliente;
use Portal\Comercial\Cliente\Dominio\ClienteUnidade;
use Portal\Comercial\Cliente\Dominio\ContatoCliente;
use Portal\Comercial\Cliente\Dominio\DocumentoCliente;
use Portal\Comercial\Cliente\Dominio\EnderecoCliente;
use Portal\Comercial\Cliente\Dominio\FiltroClientes;
use Portal\Comercial\Cliente\Dominio\RepositorioClientes;
use Portal\Comercial\Cliente\Dominio\SituacaoCliente;
use Portal\Core\Confiabilidade\ConflitoVersao;
use Portal\Core\Confiabilidade\MetadadosOperacao;
use Portal\Core\Confiabilidade\RegistradorAuditoriaPdo;
use Portal\Core\Seguranca\Autorizador;
use Portal\Core\Seguranca\ContextoAcesso;
use Throwable;

final readonly class ServicoClientes
{
    public function __construct(
        private PDO $pdo,
        private RepositorioClientes $repositorio,
        private Autorizador $autorizador,
        private RegistradorAuditoriaPdo $auditoria,
    ) {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function criar(
        ContextoAcesso $contexto,
        ComandoCriarCliente $comando,
        MetadadosOperacao $metadados,
    ): Cliente {
        $this->autorizador->exigir(
            $contexto,
            'cliente',
            'criar',
            $comando->contratanteId,
            $comando->unidadeOrigemId,
        );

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
            $this->repositorio->salvar($cliente);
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
        $this->autorizador->exigir(
            $contexto,
            'cliente',
            'consultar',
            $contexto->contratanteId,
            $unidadeId,
        );
    }

    /** @return list<Cliente> */
    public function listar(ContextoAcesso $contexto, string $unidadeId, FiltroClientes $filtro): array
    {
        if (strcasecmp($contexto->contratanteId, $filtro->contratanteId) !== 0) {
            throw new \Portal\Core\Seguranca\AcessoNegado('Operação não autorizada.');
        }
        $this->autorizarConsulta($contexto, $unidadeId);

        return $this->repositorio->buscar($filtro);
    }

    public function consultar(ContextoAcesso $contexto, string $clienteId, string $unidadeId): Cliente
    {
        $this->autorizarConsulta($contexto, $unidadeId);

        return $this->repositorio->obter($contexto->contratanteId, $clienteId);
    }

    public function alterar(
        ContextoAcesso $contexto,
        string $clienteId,
        string $unidadeId,
        int $versaoEsperada,
        callable $alteracao,
        MetadadosOperacao $metadados,
    ): Cliente {
        $this->autorizador->exigir(
            $contexto,
            'cliente',
            'alterar',
            $contexto->contratanteId,
            $unidadeId,
        );

        return $this->transacionar(function () use (
            $contexto,
            $clienteId,
            $versaoEsperada,
            $alteracao,
            $metadados,
        ): Cliente {
            $cliente = $this->repositorio->obter($contexto->contratanteId, $clienteId);
            if ($cliente->versao() !== $versaoEsperada) {
                throw new ConflitoVersao('A versão informada para o Cliente está desatualizada.');
            }
            $antes = $this->dadosAuditoria($cliente);
            $alteracao($cliente);
            $this->repositorio->salvar($cliente);
            $this->auditoria->registrar(
                $contexto,
                'cliente',
                $cliente->id(),
                $versaoEsperada,
                $cliente->versao(),
                $antes,
                $this->dadosAuditoria($cliente),
                $metadados,
            );

            return $cliente;
        });
    }

    public function habilitarUnidade(
        ContextoAcesso $contexto,
        string $clienteId,
        string $unidadeId,
        int $versaoEsperada,
        ClienteUnidade $vinculo,
        MetadadosOperacao $metadados,
    ): Cliente {
        return $this->alterar(
            $contexto,
            $clienteId,
            $unidadeId,
            $versaoEsperada,
            static function (Cliente $cliente) use ($vinculo): void {
                $cliente->habilitarUnidade($vinculo);
            },
            $metadados,
        );
    }

    public function alterarSituacao(
        ContextoAcesso $contexto,
        string $clienteId,
        string $unidadeId,
        int $versaoEsperada,
        SituacaoCliente $situacao,
        MetadadosOperacao $metadados,
    ): Cliente {
        return $this->alterar(
            $contexto,
            $clienteId,
            $unidadeId,
            $versaoEsperada,
            static function (Cliente $cliente) use ($situacao): void {
                $cliente->alterarSituacao($situacao);
            },
            $metadados,
        );
    }

    public function adicionarDocumento(
        ContextoAcesso $contexto,
        string $clienteId,
        string $unidadeId,
        int $versaoEsperada,
        DocumentoCliente $documento,
        MetadadosOperacao $metadados,
    ): Cliente {
        return $this->alterar(
            $contexto,
            $clienteId,
            $unidadeId,
            $versaoEsperada,
            static function (Cliente $cliente) use ($documento): void {
                $cliente->adicionarDocumento($documento);
            },
            $metadados,
        );
    }

    public function adicionarEndereco(
        ContextoAcesso $contexto,
        string $clienteId,
        string $unidadeId,
        int $versaoEsperada,
        EnderecoCliente $endereco,
        MetadadosOperacao $metadados,
    ): Cliente {
        return $this->alterar(
            $contexto,
            $clienteId,
            $unidadeId,
            $versaoEsperada,
            static function (Cliente $cliente) use ($endereco): void {
                $cliente->adicionarEndereco($endereco);
            },
            $metadados,
        );
    }

    public function adicionarContato(
        ContextoAcesso $contexto,
        string $clienteId,
        string $unidadeId,
        int $versaoEsperada,
        ContatoCliente $contato,
        MetadadosOperacao $metadados,
    ): Cliente {
        return $this->alterar(
            $contexto,
            $clienteId,
            $unidadeId,
            $versaoEsperada,
            static function (Cliente $cliente) use ($contato): void {
                $cliente->adicionarContato($contato);
            },
            $metadados,
        );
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
            'inicioEm' => $documento->inicioEm()->format(DATE_ATOM),
            'fimEm' => $documento->fimEm()?->format(DATE_ATOM),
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
            'numero' => $endereco->numero,
            'complemento' => $endereco->complemento,
            'semNumero' => $endereco->semNumero,
            'cepGenerico' => $endereco->cepGenerico,
            'latitude' => $endereco->latitude,
            'longitude' => $endereco->longitude,
            'inicioEm' => $endereco->inicioEm->format(DATE_ATOM),
            'fimEm' => $endereco->fimEm?->format(DATE_ATOM),
            'origem' => $endereco->origem,
        ], $cliente->enderecos());
        $contatos = array_map(static fn (ContatoCliente $contato): array => [
            'id' => $contato->id,
            'meio' => $contato->meio,
            'valor' => $contato->valor,
            'inicioEm' => $contato->inicioEm->format(DATE_ATOM),
            'fimEm' => $contato->fimEm?->format(DATE_ATOM),
            'origem' => $contato->origem,
            'tipos' => array_map(static fn (array $vinculo): array => [
                'tipoId' => $vinculo['tipo']->id,
                'principal' => $vinculo['principal'],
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
