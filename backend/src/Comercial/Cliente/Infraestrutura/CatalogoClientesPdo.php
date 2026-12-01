<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Infraestrutura;

use InvalidArgumentException;
use PDO;
use Portal\Comercial\Cliente\Dominio\NormalizadorLocalidade;
use Portal\Core\Seguranca\AcessoNegado;

final readonly class CatalogoClientesPdo
{
    /** Nomes externos mapeados para identificadores SQL fixos. */
    private const array CATALOGOS = [
        'situacoes' => ['situacao_cliente', ['codigo', 'nome', 'comportamento', 'ativo']],
        'tipos-documento' => ['tipo_documento', ['codigo', 'nome', 'mascara', 'enviar_com_mascara', 'valor_padrao', 'ativo']],
        'tipos-endereco' => ['tipo_endereco', ['codigo', 'nome', 'ativo']],
        'tipos-contato' => ['tipo_contato', ['codigo', 'nome', 'ativo']],
        'aplicativos-comunicacao' => ['aplicativo_comunicacao', ['codigo', 'nome', 'ativo']],
        'paises' => ['pais', ['nome', 'ativo']],
        'estados' => ['estado', ['pais_id', 'nome', 'ativo']],
        'cidades' => ['cidade', ['estado_id', 'nome', 'codigo_ibge', 'ativo']],
        'bairros' => ['bairro', ['cidade_id', 'nome', 'ativo']],
    ];

    public function __construct(private PDO $pdo) {}

    /** @return array{array, array} Antes e depois, na transação do serviço. */
    public function salvar(string $contratante, string $catalogo, string $id, array $dados): array
    {
        [$tabela, $campos] = self::CATALOGOS[$catalogo] ?? throw new InvalidArgumentException('Catálogo desconhecido.');
        if ($dados === [] || array_diff(array_keys($dados), $campos) !== []) {
            throw new InvalidArgumentException('Campos de catálogo inválidos.');
        }
        foreach (['ativo', 'enviar_com_mascara'] as $campo) {
            if (array_key_exists($campo, $dados)) {
                if (!is_bool($dados[$campo])) {
                    throw new InvalidArgumentException('Indicador de catálogo inválido.');
                }
                $dados[$campo] = $dados[$campo] ? 'true' : 'false';
            }
        }
        if (isset($dados['nome']) && in_array($tabela, ['pais', 'estado', 'cidade', 'bairro'], true)) {
            $dados['nome_normalizado'] = NormalizadorLocalidade::normalizar($dados['nome']);
        }
        $consulta = $this->pdo->prepare("SELECT * FROM {$tabela} WHERE contratante_id = ? AND id = ? FOR UPDATE");
        $consulta->execute([$contratante, $id]);
        $antes = $consulta->fetch(PDO::FETCH_ASSOC);
        $colunas = array_keys($dados);
        $parametros = $dados + ['contratante' => $contratante, 'identificador' => $id];
        if ($antes === false) {
            $nomes = implode(', ', $colunas);
            $valores = ':' . implode(', :', $colunas);
            $sql = "INSERT INTO {$tabela} (contratante_id, id, {$nomes}) VALUES (:contratante, :identificador, {$valores})
                    ON CONFLICT (id) DO NOTHING RETURNING *";
        } else {
            $camposSql = implode(', ', array_map(static fn (string $campo): string => "{$campo} = :{$campo}", $colunas));
            $sql = "UPDATE {$tabela} SET {$camposSql} WHERE contratante_id = :contratante AND id = :identificador RETURNING *";
        }
        $gravar = $this->pdo->prepare($sql);
        $gravar->execute($parametros);
        $depois = $gravar->fetch(PDO::FETCH_ASSOC);
        if ($depois === false) {
            throw new AcessoNegado('Operação não autorizada.');
        }

        return [$antes === false ? [] : $antes, $depois];
    }
}
