<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Infraestrutura;

use DateTimeImmutable;
use PDO;
use Portal\Comercial\Cliente\Dominio\AplicativoComunicacao;
use Portal\Comercial\Cliente\Dominio\Cliente;
use Portal\Comercial\Cliente\Dominio\ClienteUnidade;
use Portal\Comercial\Cliente\Dominio\ClienteNaoEncontrado;
use Portal\Comercial\Cliente\Dominio\ContatoCliente;
use Portal\Comercial\Cliente\Dominio\DocumentoCliente;
use Portal\Comercial\Cliente\Dominio\EnderecoCliente;
use Portal\Comercial\Cliente\Dominio\FiltroClientes;
use Portal\Comercial\Cliente\Dominio\RepositorioClientes;
use Portal\Comercial\Cliente\Dominio\SituacaoCliente;
use Portal\Comercial\Cliente\Dominio\TipoContato;
use Portal\Comercial\Cliente\Dominio\TipoDocumento;
use Portal\Core\Confiabilidade\ConflitoVersao;
use Portal\Core\Seguranca\AcessoNegado;
use Throwable;

final readonly class RepositorioClientesPdo implements RepositorioClientes
{
    public function __construct(private PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function usaConexao(PDO $pdo): bool
    {
        return $this->pdo === $pdo;
    }

    public function salvar(Cliente $cliente): void
    {
        $versaoAnterior = $cliente->versao();
        $versaoNova = $versaoAnterior + 1;

        $this->transacionar(function () use ($cliente, $versaoAnterior): void {
            if ($versaoAnterior === 0) {
                $comando = $this->pdo->prepare(
                    'INSERT INTO cliente (
                        id, contratante_id, codigo_erp_padrao, nome_abreviado, razao_social, situacao_padrao_id, versao
                     ) VALUES (
                        :id, :contratante, :codigo, :nome, :razao, :situacao, 1
                     )',
                );
                $comando->execute($this->dadosCliente($cliente));
            } else {
                $comando = $this->pdo->prepare(
                    'UPDATE cliente
                        SET codigo_erp_padrao = :codigo,
                            nome_abreviado = :nome,
                            razao_social = :razao,
                            situacao_padrao_id = :situacao,
                            versao = versao + 1,
                            atualizado_em = CURRENT_TIMESTAMP
                      WHERE id = :id
                        AND contratante_id = :contratante
                        AND versao = :versao',
                );
                $dados = $this->dadosCliente($cliente);
                $dados['versao'] = $versaoAnterior;
                $comando->execute($dados);
                if ($comando->rowCount() !== 1) {
                    throw new ConflitoVersao('O Cliente foi alterado por outra operação.');
                }
            }

            $this->salvarUnidades($cliente);
            $this->salvarDocumentos($cliente);
            $this->salvarEnderecos($cliente);
            $this->salvarContatos($cliente);
        });

        $cliente->confirmarPersistencia($versaoAnterior, $versaoNova);
    }

    public function obter(string $contratanteId, string $clienteId): Cliente
    {
        // Todos os SELECTs da instrução compartilham o snapshot do PostgreSQL,
        // inclusive dentro de uma transação READ COMMITTED aberta pelo chamador.
        $comando = $this->pdo->prepare(<<<'SQL'
            SELECT c.id, c.contratante_id, c.codigo_erp_padrao, c.nome_abreviado, c.razao_social, c.versao,
                   s.id AS situacao_id, s.codigo AS situacao_codigo, s.comportamento AS situacao_comportamento,
                   COALESCE((
                       SELECT jsonb_agg(to_jsonb(u) ORDER BY u.unidade_id)
                         FROM (
                             SELECT cu.unidade_id, cu.codigo_erp_excecao, cu.situacao_excecao_id,
                                    su.codigo AS situacao_codigo, su.comportamento AS situacao_comportamento
                               FROM cliente_unidade cu
                               LEFT JOIN situacao_cliente su ON (su.contratante_id, su.id) = (cu.contratante_id, cu.situacao_excecao_id)
                              WHERE (cu.contratante_id, cu.cliente_id) = (c.contratante_id, c.id)
                         ) u
                   ), '[]') AS unidades,
                   COALESCE((
                       SELECT jsonb_agg(to_jsonb(doc) ORDER BY doc.inicio_em, doc.id)
                         FROM (
                             SELECT d.id, d.valor, d.inicio_em, d.fim_em, d.origem,
                                    t.id AS tipo_id, t.codigo AS tipo_codigo, t.nome AS tipo_nome, t.mascara,
                                    t.enviar_com_mascara, t.valor_padrao, t.ativo AS tipo_ativo
                               FROM cliente_documento d
                               JOIN tipo_documento t ON (t.contratante_id, t.id) = (d.contratante_id, d.tipo_documento_id)
                              WHERE (d.contratante_id, d.cliente_id) = (c.contratante_id, c.id)
                         ) doc
                   ), '[]') AS documentos,
                   COALESCE((
                       SELECT jsonb_agg(to_jsonb(e) ORDER BY e.inicio_em, e.id)
                         FROM (
                             SELECT en.*, COALESCE((
                                 SELECT jsonb_agg(jsonb_build_object('tipoId', et.tipo_endereco_id, 'padrao', et.padrao,
                                                                    'periodosPreferencia', json_preferencia_cliente(et.periodos_preferencia))
                                                  ORDER BY et.tipo_endereco_id)
                                   FROM cliente_endereco_tipo et
                                  WHERE (et.contratante_id, et.cliente_id, et.cliente_endereco_id) = (en.contratante_id, en.cliente_id, en.id)
                             ), '[]') AS tipos
                               FROM cliente_endereco en
                              WHERE (en.contratante_id, en.cliente_id) = (c.contratante_id, c.id)
                         ) e
                   ), '[]') AS enderecos,
                   COALESCE((
                       SELECT jsonb_agg(to_jsonb(co) ORDER BY co.inicio_em, co.id)
                         FROM (
                             SELECT ct.*, COALESCE((
                                 SELECT jsonb_agg(to_jsonb(t) || jsonb_build_object('principal', vt.principal,
                                                 'periodosPreferencia', json_preferencia_cliente(vt.periodos_preferencia)) ORDER BY t.id)
                                   FROM cliente_contato_tipo vt
                                   JOIN tipo_contato t ON (t.contratante_id, t.id) = (vt.contratante_id, vt.tipo_contato_id)
                                  WHERE (vt.contratante_id, vt.cliente_id, vt.cliente_contato_id) = (ct.contratante_id, ct.cliente_id, ct.id)
                             ), '[]') AS tipos, COALESCE((
                                 SELECT jsonb_agg(to_jsonb(ac) ORDER BY ac.id)
                                   FROM cliente_contato_aplicativo va
                                   JOIN aplicativo_comunicacao ac ON (ac.contratante_id, ac.id) = (va.contratante_id, va.aplicativo_comunicacao_id)
                                  WHERE (va.contratante_id, va.cliente_id, va.cliente_contato_id) = (ct.contratante_id, ct.cliente_id, ct.id)
                             ), '[]') AS aplicativos
                               FROM cliente_contato ct
                              WHERE (ct.contratante_id, ct.cliente_id) = (c.contratante_id, c.id)
                         ) co
                   ), '[]') AS contatos
              FROM cliente c
              JOIN situacao_cliente s ON (s.contratante_id, s.id) = (c.contratante_id, c.situacao_padrao_id)
             WHERE c.contratante_id = :contratante AND c.id = :id
            SQL);
        $comando->execute(['contratante' => $contratanteId, 'id' => $clienteId]);
        $linha = $comando->fetch(PDO::FETCH_ASSOC);
        if ($linha === false) {
            throw new ClienteNaoEncontrado('Operação não autorizada.');
        }

        $situacao = SituacaoCliente::criar(
            (string) $linha['situacao_id'],
            (string) $linha['situacao_codigo'],
            (string) $linha['situacao_comportamento'],
        );

        return Cliente::reconstituir(
            id: (string) $linha['id'],
            contratanteId: (string) $linha['contratante_id'],
            nomeAbreviado: $linha['nome_abreviado'] === null ? null : (string) $linha['nome_abreviado'],
            razaoSocial: $linha['razao_social'] === null ? null : (string) $linha['razao_social'],
            situacao: $situacao,
            codigoErpPadrao: $linha['codigo_erp_padrao'] === null ? null : (string) $linha['codigo_erp_padrao'],
            versao: (int) $linha['versao'],
            unidades: $this->reconstituirUnidades($contratanteId, $clienteId, json_decode($linha['unidades'], true, flags: JSON_THROW_ON_ERROR)),
            documentos: $this->reconstituirDocumentos($contratanteId, $clienteId, json_decode($linha['documentos'], true, flags: JSON_THROW_ON_ERROR)),
            enderecos: $this->reconstituirEnderecos($contratanteId, $clienteId, json_decode($linha['enderecos'], true, flags: JSON_THROW_ON_ERROR)),
            contatos: $this->reconstituirContatos($contratanteId, $clienteId, json_decode($linha['contatos'], true, flags: JSON_THROW_ON_ERROR)),
        );
    }

    public function buscar(FiltroClientes $filtro, ?string $unidadeId = null): array
    {
        $condicoes = ['c.contratante_id = :contratante'];
        $parametros = ['contratante' => $filtro->contratanteId];
        if ($filtro->texto !== null) {
            $condicoes[] = '(c.nome_abreviado ILIKE :texto_nome
                OR c.razao_social ILIKE :texto_razao
                OR c.codigo_erp_padrao ILIKE :texto_codigo)';
            $busca = '%' . $filtro->texto . '%';
            $parametros['texto_nome'] = $busca;
            $parametros['texto_razao'] = $busca;
            $parametros['texto_codigo'] = $busca;
        }
        if ($filtro->situacaoId !== null) {
            if ($unidadeId === null) {
                $condicoes[] = 'c.situacao_padrao_id = :situacao';
            } else {
                $condicoes[] = 'COALESCE((SELECT u.situacao_excecao_id FROM cliente_unidade u
                    WHERE (u.contratante_id, u.cliente_id) = (c.contratante_id, c.id)
                      AND u.unidade_id = :unidade), c.situacao_padrao_id) = :situacao';
                $parametros['unidade'] = $unidadeId;
            }
            $parametros['situacao'] = $filtro->situacaoId;
        }

        $sql = 'SELECT c.id
                  FROM cliente c
                 WHERE ' . implode(' AND ', $condicoes) . '
                 ORDER BY lower(COALESCE(c.nome_abreviado, c.razao_social, \'\')), c.id
                 LIMIT :limite OFFSET :deslocamento';
        $comando = $this->pdo->prepare($sql);
        foreach ($parametros as $nome => $valor) {
            $comando->bindValue(':' . $nome, $valor);
        }
        $comando->bindValue(':limite', $filtro->limite, PDO::PARAM_INT);
        $comando->bindValue(':deslocamento', $filtro->deslocamento, PDO::PARAM_INT);
        $comando->execute();

        $clientes = [];
        foreach ($comando->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $clientes[] = $this->obter($filtro->contratanteId, (string) $id);
        }

        return $clientes;
    }

    /** @return array<string, mixed> */
    private function dadosCliente(Cliente $cliente): array
    {
        return [
            'id' => $cliente->id(),
            'contratante' => $cliente->contratanteId(),
            'codigo' => $cliente->codigoErpPadrao(),
            'nome' => $cliente->nomeAbreviado(),
            'razao' => $cliente->razaoSocial(),
            'situacao' => $cliente->situacao()->id(),
        ];
    }

    private function salvarUnidades(Cliente $cliente): void
    {
        $comando = $this->pdo->prepare(
            'INSERT INTO cliente_unidade (
                contratante_id, cliente_id, unidade_id, codigo_erp_excecao, situacao_excecao_id
             ) VALUES (
                :contratante, :cliente, :unidade, :codigo, :situacao
             )
             ON CONFLICT (contratante_id, cliente_id, unidade_id) DO UPDATE
                SET codigo_erp_excecao = EXCLUDED.codigo_erp_excecao,
                    situacao_excecao_id = EXCLUDED.situacao_excecao_id',
        );
        foreach ($cliente->unidades() as $unidade) {
            $comando->execute([
                'contratante' => $cliente->contratanteId(),
                'cliente' => $cliente->id(),
                'unidade' => $unidade->unidadeId(),
                'codigo' => $unidade->codigoErpExcecao(),
                'situacao' => $unidade->situacaoExcecao()?->id(),
            ]);
        }
    }

    private function salvarDocumentos(Cliente $cliente): void
    {
        $comando = $this->pdo->prepare(
            'INSERT INTO cliente_documento (
                id, contratante_id, cliente_id, tipo_documento_id, valor, inicio_em, fim_em, origem
             ) VALUES (
                :id, :contratante, :cliente, :tipo, :valor, :inicio, :fim, :origem
             )
             ON CONFLICT (id) DO UPDATE
                SET tipo_documento_id = EXCLUDED.tipo_documento_id,
                    valor = EXCLUDED.valor,
                    inicio_em = EXCLUDED.inicio_em,
                    fim_em = EXCLUDED.fim_em,
                    origem = EXCLUDED.origem
              WHERE cliente_documento.contratante_id = EXCLUDED.contratante_id
                AND cliente_documento.cliente_id = EXCLUDED.cliente_id
                AND (cliente_documento.tipo_documento_id, cliente_documento.valor, cliente_documento.inicio_em,
                     cliente_documento.fim_em, cliente_documento.origem)
                    IS DISTINCT FROM (EXCLUDED.tipo_documento_id, EXCLUDED.valor, EXCLUDED.inicio_em,
                                      EXCLUDED.fim_em, EXCLUDED.origem)',
        );
        $mesmoTitular = $this->pdo->prepare(
            'SELECT 1 FROM cliente_documento WHERE contratante_id = ? AND cliente_id = ? AND id = ?',
        );
        foreach ($cliente->documentos() as $documento) {
            $comando->execute([
                'id' => $documento->id(),
                'contratante' => $cliente->contratanteId(),
                'cliente' => $cliente->id(),
                'tipo' => $documento->tipo()->id(),
                'valor' => $documento->valorPuro(),
                'inicio' => $documento->inicioEm()->format('Y-m-d\TH:i:s.uP'),
                'fim' => $documento->fimEm()?->format('Y-m-d\TH:i:s.uP'),
                'origem' => $documento->origem(),
            ]);
            if ($comando->rowCount() !== 1) {
                $mesmoTitular->execute([$cliente->contratanteId(), $cliente->id(), $documento->id()]);
                if (!$mesmoTitular->fetchColumn()) {
                    throw new AcessoNegado('Operação não autorizada.');
                }
            }
        }
    }

    private function salvarEnderecos(Cliente $cliente): void
    {
        $comando = $this->pdo->prepare(
            'INSERT INTO cliente_endereco (
                id, contratante_id, cliente_id, pais_id, estado_id, cidade_id, bairro_id, cep, logradouro,
                numero, complemento, sem_numero, cep_generico, latitude, longitude, inicio_em, fim_em, origem
             ) VALUES (
                :id, :contratante, :cliente, :pais, :estado, :cidade, :bairro, :cep, :logradouro,
                :numero, :complemento, :sem_numero, :cep_generico, :latitude, :longitude, :inicio, :fim, :origem
             )
             ON CONFLICT (id) DO UPDATE
                SET pais_id = EXCLUDED.pais_id,
                    estado_id = EXCLUDED.estado_id,
                    cidade_id = EXCLUDED.cidade_id,
                    bairro_id = EXCLUDED.bairro_id,
                    cep = EXCLUDED.cep,
                    logradouro = EXCLUDED.logradouro,
                    numero = EXCLUDED.numero,
                    complemento = EXCLUDED.complemento,
                    sem_numero = EXCLUDED.sem_numero,
                    cep_generico = EXCLUDED.cep_generico,
                    latitude = EXCLUDED.latitude,
                    longitude = EXCLUDED.longitude,
                    inicio_em = EXCLUDED.inicio_em,
                    fim_em = EXCLUDED.fim_em,
                    origem = EXCLUDED.origem
              WHERE cliente_endereco.contratante_id = EXCLUDED.contratante_id
                AND cliente_endereco.cliente_id = EXCLUDED.cliente_id',
        );
        // A revisão já contém os períodos que serão reinstalados na mesma transação.
        $base = ['contratante' => $cliente->contratanteId(), 'cliente' => $cliente->id()];
        $escopo = 'WHERE contratante_id = :contratante AND cliente_id = :cliente';
        $this->pdo->prepare("UPDATE cliente_endereco_tipo SET periodos_preferencia = '{}'
                             {$escopo} AND NOT isempty(periodos_preferencia)")->execute($base);
        $this->pdo->prepare("DELETE FROM cliente_endereco_tipo {$escopo}")->execute($base);
        $inserirTipo = $this->pdo->prepare(
            'INSERT INTO cliente_endereco_tipo (contratante_id, cliente_id, cliente_endereco_id, tipo_endereco_id, padrao, periodos_preferencia)
             VALUES (:contratante, :cliente, :endereco, :tipo, :padrao, periodos_preferencia_cliente(CAST(:periodos AS jsonb)))',
        );
        foreach ($cliente->enderecos() as $endereco) {
            $comando->execute([
                'id' => $endereco->id,
                'contratante' => $cliente->contratanteId(),
                'cliente' => $cliente->id(),
                'pais' => $endereco->paisId,
                'estado' => $endereco->estadoId,
                'cidade' => $endereco->cidadeId,
                'bairro' => $endereco->bairroId,
                'cep' => $endereco->cep,
                'logradouro' => $endereco->logradouro,
                'numero' => $endereco->numero,
                'complemento' => $endereco->complemento,
                'sem_numero' => $endereco->semNumero ? 'true' : 'false',
                'cep_generico' => $endereco->cepGenerico ? 'true' : 'false',
                'latitude' => $endereco->latitude,
                'longitude' => $endereco->longitude,
                'inicio' => $endereco->inicioEm->format('Y-m-d\TH:i:s.uP'),
                'fim' => $endereco->fimEm?->format('Y-m-d\TH:i:s.uP'),
                'origem' => $endereco->origem,
            ]);
            if ($comando->rowCount() !== 1) {
                throw new AcessoNegado('Operação não autorizada.');
            }
            foreach ($endereco->tipos as $tipo) {
                $inserirTipo->execute($base + [
                    'endereco' => $endereco->id,
                    'tipo' => $tipo['tipoId'],
                    'padrao' => $tipo['padrao'] ? 'true' : 'false',
                    'periodos' => json_encode($endereco->periodosPreferencia($tipo['tipoId']), JSON_THROW_ON_ERROR),
                ]);
            }
        }
    }

    private function salvarContatos(Cliente $cliente): void
    {
        $comando = $this->pdo->prepare(
            'INSERT INTO cliente_contato (
                id, contratante_id, cliente_id, meio, valor, inicio_em, fim_em, origem
             ) VALUES (
                :id, :contratante, :cliente, :meio, :valor, :inicio, :fim, :origem
             )
             ON CONFLICT (id) DO UPDATE
                SET meio = EXCLUDED.meio,
                    valor = EXCLUDED.valor,
                    inicio_em = EXCLUDED.inicio_em,
                    fim_em = EXCLUDED.fim_em,
                    origem = EXCLUDED.origem
              WHERE cliente_contato.contratante_id = EXCLUDED.contratante_id
                AND cliente_contato.cliente_id = EXCLUDED.cliente_id',
        );
        $escopoTipo = 'WHERE contratante_id = :contratante AND cliente_id = :cliente AND cliente_contato_id = :contato';
        $limparPeriodos = $this->pdo->prepare(
            "UPDATE cliente_contato_tipo SET periodos_preferencia = '{}' {$escopoTipo} AND NOT isempty(periodos_preferencia)",
        );
        $apagarTipos = $this->pdo->prepare("DELETE FROM cliente_contato_tipo {$escopoTipo}");
        $inserirTipo = $this->pdo->prepare(
            'INSERT INTO cliente_contato_tipo (
                contratante_id, cliente_id, cliente_contato_id, tipo_contato_id, principal, periodos_preferencia
             ) VALUES (:contratante, :cliente, :contato, :tipo, :principal, periodos_preferencia_cliente(CAST(:periodos AS jsonb)))',
        );
        $apagarAplicativos = $this->pdo->prepare(
            'DELETE FROM cliente_contato_aplicativo
              WHERE contratante_id = :contratante AND cliente_id = :cliente AND cliente_contato_id = :contato',
        );
        $inserirAplicativo = $this->pdo->prepare(
            'INSERT INTO cliente_contato_aplicativo (
                contratante_id, cliente_id, cliente_contato_id, aplicativo_comunicacao_id
             ) VALUES (:contratante, :cliente, :contato, :aplicativo)',
        );

        foreach ($cliente->contatos() as $contato) {
            $base = [
                'contratante' => $cliente->contratanteId(),
                'cliente' => $cliente->id(),
                'contato' => $contato->id,
            ];
            $limparPeriodos->execute($base);
            $apagarTipos->execute($base);
            $apagarAplicativos->execute($base);
        }

        foreach ($cliente->contatos() as $contato) {
            $base = [
                'contratante' => $cliente->contratanteId(),
                'cliente' => $cliente->id(),
                'contato' => $contato->id,
            ];
            $comando->execute([
                'id' => $contato->id,
                'contratante' => $cliente->contratanteId(),
                'cliente' => $cliente->id(),
                'meio' => $contato->meio,
                'valor' => $contato->valor,
                'inicio' => $contato->inicioEm->format('Y-m-d\TH:i:s.uP'),
                'fim' => $contato->fimEm?->format('Y-m-d\TH:i:s.uP'),
                'origem' => $contato->origem,
            ]);
            if ($comando->rowCount() !== 1) {
                throw new AcessoNegado('Operação não autorizada.');
            }

            foreach ($contato->tipos as $vinculo) {
                $inserirTipo->execute($base + [
                    'tipo' => $vinculo['tipo']->id,
                    'principal' => $vinculo['principal'] ? 'true' : 'false',
                    'periodos' => json_encode($contato->periodosPreferencia($vinculo['tipo']->id), JSON_THROW_ON_ERROR),
                ]);
            }
            foreach ($contato->aplicativos as $aplicativo) {
                $inserirAplicativo->execute($base + ['aplicativo' => $aplicativo->id]);
            }
        }
    }

    /** @return list<ClienteUnidade> */
    private function reconstituirUnidades(string $contratanteId, string $clienteId, array $linhas): array
    {
        $unidades = [];
        foreach ($linhas as $linha) {
            $situacao = $linha['situacao_excecao_id'] === null ? null : SituacaoCliente::criar(
                (string) $linha['situacao_excecao_id'],
                (string) $linha['situacao_codigo'],
                (string) $linha['situacao_comportamento'],
            );
            $unidades[] = ClienteUnidade::habilitar(
                $contratanteId,
                $clienteId,
                (string) $linha['unidade_id'],
                $linha['codigo_erp_excecao'] === null ? null : (string) $linha['codigo_erp_excecao'],
                $situacao,
            );
        }

        return $unidades;
    }

    /** @return list<DocumentoCliente> */
    private function reconstituirDocumentos(string $contratanteId, string $clienteId, array $linhas): array
    {
        $documentos = [];
        foreach ($linhas as $linha) {
            $tipo = TipoDocumento::criar(
                (string) $linha['tipo_id'],
                $contratanteId,
                (string) $linha['tipo_codigo'],
                (string) $linha['tipo_nome'],
                $linha['mascara'] === null ? null : (string) $linha['mascara'],
                $this->booleano($linha['enviar_com_mascara']),
                $linha['valor_padrao'] === null ? null : (string) $linha['valor_padrao'],
                $this->booleano($linha['tipo_ativo']),
            );
            $documentos[] = DocumentoCliente::reconstituir(
                (string) $linha['id'],
                $contratanteId,
                $clienteId,
                $tipo,
                (string) $linha['valor'],
                new DateTimeImmutable((string) $linha['inicio_em']),
                $linha['fim_em'] === null ? null : new DateTimeImmutable((string) $linha['fim_em']),
                (string) $linha['origem'],
            );
        }

        return $documentos;
    }

    /** @return list<EnderecoCliente> */
    private function reconstituirEnderecos(string $contratanteId, string $clienteId, array $linhas): array
    {
        $enderecos = [];
        foreach ($linhas as $linha) {
            $enderecos[] = new EnderecoCliente(
                id: (string) $linha['id'],
                contratanteId: $contratanteId,
                clienteId: $clienteId,
                paisId: (string) $linha['pais_id'],
                estadoId: $linha['estado_id'] === null ? null : (string) $linha['estado_id'],
                cidadeId: $linha['cidade_id'] === null ? null : (string) $linha['cidade_id'],
                bairroId: $linha['bairro_id'] === null ? null : (string) $linha['bairro_id'],
                cep: $linha['cep'] === null ? null : (string) $linha['cep'],
                logradouro: (string) $linha['logradouro'],
                numero: $linha['numero'] === null ? null : (string) $linha['numero'],
                complemento: $linha['complemento'] === null ? null : (string) $linha['complemento'],
                semNumero: $this->booleano($linha['sem_numero']),
                cepGenerico: $this->booleano($linha['cep_generico']),
                latitude: $linha['latitude'] === null ? null : (float) $linha['latitude'],
                longitude: $linha['longitude'] === null ? null : (float) $linha['longitude'],
                inicioEm: new DateTimeImmutable((string) $linha['inicio_em']),
                fimEm: $linha['fim_em'] === null ? null : new DateTimeImmutable((string) $linha['fim_em']),
                origem: (string) $linha['origem'],
                tipos: $linha['tipos'],
            );
        }

        return $enderecos;
    }

    /** @return list<ContatoCliente> */
    private function reconstituirContatos(string $contratanteId, string $clienteId, array $linhas): array
    {
        $contatos = [];
        foreach ($linhas as $linha) {
            $contatoId = (string) $linha['id'];
            $contatos[] = new ContatoCliente(
                id: $contatoId,
                contratanteId: $contratanteId,
                clienteId: $clienteId,
                meio: (string) $linha['meio'],
                valor: (string) $linha['valor'],
                inicioEm: new DateTimeImmutable((string) $linha['inicio_em']),
                fimEm: $linha['fim_em'] === null ? null : new DateTimeImmutable((string) $linha['fim_em']),
                origem: (string) $linha['origem'],
                tipos: $this->reconstituirTiposContato($contratanteId, $linha['tipos']),
                aplicativos: $this->reconstituirAplicativosContato($contratanteId, $linha['aplicativos']),
            );
        }

        return $contatos;
    }

    /** @return list<array{tipo: TipoContato, principal: bool}> */
    private function reconstituirTiposContato(string $contratanteId, array $linhas): array
    {
        $tipos = [];
        foreach ($linhas as $linha) {
            $tipos[] = [
                'tipo' => new TipoContato(
                    (string) $linha['id'],
                    $contratanteId,
                    (string) $linha['codigo'],
                    (string) $linha['nome'],
                    $this->booleano($linha['ativo']),
                ),
                'principal' => $this->booleano($linha['principal']),
                'periodosPreferencia' => $linha['periodosPreferencia'],
            ];
        }

        return $tipos;
    }

    /** @return list<AplicativoComunicacao> */
    private function reconstituirAplicativosContato(string $contratanteId, array $linhas): array
    {
        $aplicativos = [];
        foreach ($linhas as $linha) {
            $aplicativos[] = new AplicativoComunicacao(
                (string) $linha['id'],
                $contratanteId,
                (string) $linha['codigo'],
                (string) $linha['nome'],
                $this->booleano($linha['ativo']),
            );
        }

        return $aplicativos;
    }

    private function booleano(mixed $valor): bool
    {
        return $valor === true || $valor === 1 || $valor === '1' || $valor === 't' || $valor === 'true';
    }

    private function transacionar(callable $acao): void
    {
        $externa = $this->pdo->inTransaction();
        if ($externa) {
            $this->pdo->exec('SAVEPOINT repositorio_clientes');
        } else {
            $this->pdo->beginTransaction();
        }

        try {
            $acao();
            if ($externa) {
                $this->pdo->exec('RELEASE SAVEPOINT repositorio_clientes');
            } else {
                $this->pdo->commit();
            }
        } catch (Throwable $erro) {
            if ($externa) {
                $this->pdo->exec('ROLLBACK TO SAVEPOINT repositorio_clientes');
                $this->pdo->exec('RELEASE SAVEPOINT repositorio_clientes');
            } elseif ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $erro;
        }
    }
}
