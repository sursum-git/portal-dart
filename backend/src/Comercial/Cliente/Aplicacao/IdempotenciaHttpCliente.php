<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Aplicacao;

use Closure;
use InvalidArgumentException;
use PDO;
use Portal\Core\Seguranca\AcessoNegado;
use Portal\Core\Seguranca\ContextoAcesso;
use Throwable;

final readonly class IdempotenciaHttpCliente
{
    public function __construct(private PDO $banco, private ServicoClientes $servico) {}

    public function executar(ContextoAcesso $contexto, string $unidade, string $operacao, ?string $chave,
        array|\stdClass $corpo, string $correlacao, Closure $escrever): RespostaCliente
    {
        if (!in_array($unidade, $contexto->unidades, true)) {
            throw new AcessoNegado('Operação não autorizada.');
        }
        if ($chave === null || !preg_match('/^[\x21-\x2B\x2D-\x7E]{1,190}$/D', $chave)) {
            throw new InvalidArgumentException('Informe uma Idempotency-Key válida.');
        }
        $escopo = [$contexto->contratanteId, $contexto->usuarioId, $unidade, $operacao, $chave];
        $hash = hash('sha256', self::json(self::ordenar($corpo)));
        $externa = $this->banco->inTransaction();
        if ($externa) {
            $this->banco->exec('SAVEPOINT idempotencia_http_cliente');
        } else {
            $this->banco->beginTransaction();
        }
        try {
            $resposta = $this->executarNaTransacao($contexto, $unidade, $escopo, $corpo, $hash, $correlacao, $escrever);
            if ($externa) {
                $this->banco->exec('RELEASE SAVEPOINT idempotencia_http_cliente');
            } else {
                $this->banco->commit();
            }
            return $resposta;
        } catch (Throwable $erro) {
            if ($externa) {
                $this->banco->exec('ROLLBACK TO SAVEPOINT idempotencia_http_cliente');
                $this->banco->exec('RELEASE SAVEPOINT idempotencia_http_cliente');
            } elseif ($this->banco->inTransaction()) {
                $this->banco->rollBack();
            }
            throw $erro;
        }
    }

    private function executarNaTransacao(ContextoAcesso $contexto, string $unidade, array $escopo,
        array|\stdClass $carga, string $hash, string $correlacao, Closure $escrever): RespostaCliente
    {
        $bloqueio = $this->banco->prepare('SELECT pg_try_advisory_xact_lock(hashtextextended(?, 0))');
        $bloqueio->execute([self::json($escopo)]);
        if (!$bloqueio->fetchColumn()) {
            return RespostaCliente::erro(409, 'operacao_em_andamento', 'Esta operação está em andamento.', $correlacao);
        }
        $consulta = $this->banco->prepare('SELECT versao_hash, hash_carga, permissoes, status, cabecalhos, corpo
            FROM idempotencia_http_cliente
            WHERE (contratante_id, usuario_id, unidade_id, operacao, chave) = (?, ?, ?, ?, ?) FOR UPDATE');
        $consulta->execute($escopo);
        $registro = $consulta->fetch(PDO::FETCH_ASSOC);
        if ($registro !== false) {
            $this->servico->revalidarPermissoes($contexto, $unidade, json_decode($registro['permissoes'], true, flags: JSON_THROW_ON_ERROR));
            if ((int) $registro['versao_hash'] === 1) {
                [$legado, $ambiguo] = self::hashAntigo($carga);
                $coincide = hash_equals($registro['hash_carga'], $legado) || hash_equals($registro['hash_carga'], $hash);
                if ($coincide && $ambiguo) {
                    return RespostaCliente::erro(409, 'recibo_legado_ambiguo',
                        'O recibo antigo não identifica a carga original com segurança.', $correlacao);
                }
                if ($coincide) {
                    $promover = $this->banco->prepare('UPDATE idempotencia_http_cliente SET versao_hash = 2, hash_carga = ?
                        WHERE (contratante_id, usuario_id, unidade_id, operacao, chave) = (?, ?, ?, ?, ?) AND versao_hash = 1');
                    $promover->execute([$hash, ...$escopo]);
                }
            } else {
                $coincide = hash_equals($registro['hash_carga'], $hash);
            }
            if (!$coincide) {
                return RespostaCliente::erro(409, 'conflito_idempotencia', 'A chave já foi usada com outra carga.', $correlacao);
            }
            return new RespostaCliente((int) $registro['status'],
                json_decode($registro['cabecalhos'], true, flags: JSON_THROW_ON_ERROR),
                json_decode($registro['corpo'], true, flags: JSON_THROW_ON_ERROR));
        }
        [$resposta, $permissoes] = $this->servico->executarRegistrandoPermissoes($escrever);
        $gravar = $this->banco->prepare('INSERT INTO idempotencia_http_cliente
            (contratante_id, usuario_id, unidade_id, operacao, chave, versao_hash, hash_carga, permissoes, status, cabecalhos, corpo)
            VALUES (?, ?, ?, ?, ?, 2, ?, CAST(? AS jsonb), ?, ?, ?)');
        $gravar->execute([...$escopo, $hash, self::json($permissoes), $resposta->status,
            self::json($resposta->cabecalhos), self::json($resposta->corpo)]);
        return $resposta;
    }

    /**
     * A 014 guardava apenas o digest. Reconstrói a conversão feita na fronteira
     * HTTP antiga e identifica representações nas quais o tipo se perdeu.
     * @return array{string, bool}
     */
    private static function hashAntigo(array|\stdClass $carga): array
    {
        $corpo = (array) $carga;
        $ambiguo = self::contemFloat($corpo);
        foreach ($corpo as $nome => $campo) {
            if (!is_array($campo) || !array_is_list($campo)) { continue; }
            foreach ($campo as $indice => $item) {
                $item = $item instanceof \stdClass ? get_object_vars($item) : $item;
                if (is_array($item) && array_is_list(self::ordenarAntigo($item))) {
                    // Uma lista e um objeto com chaves 0..n podem formar o mesmo array PHP.
                    $ambiguo = true;
                }
                $corpo[$nome][$indice] = $item;
            }
        }
        return [hash('sha256', self::json(self::ordenarAntigo($corpo))), $ambiguo];
    }

    private static function ordenarAntigo(mixed $valor): mixed
    {
        if (!is_array($valor)) { return $valor; }
        if (!array_is_list($valor)) { ksort($valor, SORT_STRING); }
        return array_map(self::ordenarAntigo(...), $valor);
    }

    private static function contemFloat(mixed $valor): bool
    {
        if (is_float($valor)) { return true; }
        if (is_array($valor) || $valor instanceof \stdClass) {
            foreach ($valor as $filho) {
                if (self::contemFloat($filho)) { return true; }
            }
        }
        return false;
    }

    private static function ordenar(mixed $valor): mixed
    {
        if ($valor instanceof \stdClass || (is_array($valor) && !array_is_list($valor))) {
            $campos = (array) $valor;
            ksort($campos, SORT_STRING);
            return (object) array_map(self::ordenar(...), $campos);
        }
        if (is_array($valor)) {
            return array_map(self::ordenar(...), $valor);
        }
        if (is_float($valor) && !is_finite($valor)) {
            throw new InvalidArgumentException('Número fora da faixa representável.');
        }
        return $valor;
    }

    private static function json(mixed $valor): string
    {
        return json_encode($valor, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    }
}
