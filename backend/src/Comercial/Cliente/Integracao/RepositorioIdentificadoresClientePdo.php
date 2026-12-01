<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Integracao;

use Closure;
use DateTimeImmutable;
use PDO;

final class RepositorioIdentificadoresClientePdo implements RepositorioIdentificadoresCliente
{
    /** @var Closure(): DateTimeImmutable */
    private Closure $agora;

    public function __construct(private readonly PDO $pdo, callable $agora)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->agora = Closure::fromCallable($agora);
    }

    public function buscarPorVinculo(EntradaClienteErp $entrada): array
    {
        return $this->consultar(
            <<<'SQL'
                SELECT cliente_id
                  FROM identificador_integracao_cliente
                 WHERE contratante_id = :contratante
                   AND sistema = :sistema
                   AND unidade_id = :unidade
                   AND codigo_externo = :codigo
                   AND ativo
                 ORDER BY cliente_id
                SQL,
            [
                'contratante' => $entrada->contratanteId,
                'sistema' => $entrada->sistema,
                'unidade' => $entrada->unidadeId,
                'codigo' => $entrada->codigoExterno,
            ],
        );
    }

    public function buscarPorCorrelacao(EntradaClienteErp $entrada): array
    {
        if ($entrada->correlacaoCriacao === null) {
            return [];
        }

        return $this->consultar(
            <<<'SQL'
                SELECT cliente_id
                  FROM identificador_integracao_cliente
                 WHERE contratante_id = :contratante
                   AND sistema = :sistema
                   AND unidade_id = :unidade
                   AND correlacao_criacao = :correlacao
                   AND ativo
                 ORDER BY cliente_id
                SQL,
            [
                'contratante' => $entrada->contratanteId,
                'sistema' => $entrada->sistema,
                'unidade' => $entrada->unidadeId,
                'correlacao' => $entrada->correlacaoCriacao,
            ],
        );
    }

    public function buscarPorCodigoUnidade(EntradaClienteErp $entrada): array
    {
        return $this->consultar(
            <<<'SQL'
                SELECT cliente.id
                  FROM cliente
                  JOIN cliente_unidade
                    ON cliente_unidade.contratante_id = cliente.contratante_id
                   AND cliente_unidade.cliente_id = cliente.id
                 WHERE cliente.contratante_id = :contratante
                   AND cliente_unidade.unidade_id = :unidade
                   AND COALESCE(
                       cliente_unidade.codigo_erp_excecao,
                       cliente.codigo_erp_padrao
                   ) = :codigo
                 ORDER BY cliente.id
                SQL,
            [
                'contratante' => $entrada->contratanteId,
                'unidade' => $entrada->unidadeId,
                'codigo' => $entrada->codigoExterno,
            ],
        );
    }

    public function buscarPorCnpj(EntradaClienteErp $entrada): array
    {
        if ($entrada->cnpj === null) {
            return [];
        }

        $agora = ($this->agora)();

        return $this->consultar(
            <<<'SQL'
                SELECT DISTINCT documento.cliente_id
                  FROM cliente_documento documento
                  JOIN tipo_documento tipo
                    ON tipo.contratante_id = documento.contratante_id
                   AND tipo.id = documento.tipo_documento_id
                 WHERE documento.contratante_id = :contratante
                   AND lower(tipo.codigo) = 'cnpj'
                   AND regexp_replace(documento.valor, '[^0-9]', '', 'g') = :cnpj
                   AND documento.inicio_em <= :agora
                   AND (documento.fim_em IS NULL OR documento.fim_em > :agora)
                 ORDER BY documento.cliente_id
                SQL,
            [
                'contratante' => $entrada->contratanteId,
                'cnpj' => $entrada->cnpj,
                'agora' => $agora->format(DATE_ATOM),
            ],
        );
    }

    /** @param array<string, scalar|null> $parametros @return list<string> */
    private function consultar(string $sql, array $parametros): array
    {
        $comando = $this->pdo->prepare($sql);
        $comando->execute($parametros);

        return array_values(array_unique(array_map('strval', $comando->fetchAll(PDO::FETCH_COLUMN))));
    }
}
