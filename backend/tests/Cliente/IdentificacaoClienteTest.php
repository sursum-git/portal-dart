<?php

declare(strict_types=1);

use Portal\Comercial\Cliente\Integracao\EntradaClienteErp;
use Portal\Comercial\Cliente\Integracao\RepositorioIdentificadoresCliente;
use Portal\Comercial\Cliente\Integracao\RepositorioIdentificadoresClientePdo;
use Portal\Comercial\Cliente\Integracao\ServicoIdentificacaoCliente;

require_once __DIR__ . '/apoio_persistencia_cliente.php';

final class RepositorioIdentificadoresClienteFalso implements RepositorioIdentificadoresCliente
{
    /** @var list<string> */
    public array $vinculo = [];
    /** @var list<string> */
    public array $correlacao = [];
    /** @var list<string> */
    public array $codigoUnidade = [];
    /** @var list<string> */
    public array $cnpj = [];
    /** @var list<string> */
    public array $chamadas = [];

    public function buscarPorVinculo(EntradaClienteErp $entrada): array
    {
        $this->chamadas[] = 'vinculo';

        return $this->vinculo;
    }

    public function buscarPorCorrelacao(EntradaClienteErp $entrada): array
    {
        $this->chamadas[] = 'correlacao';

        return $this->correlacao;
    }

    public function buscarPorCodigoUnidade(EntradaClienteErp $entrada): array
    {
        $this->chamadas[] = 'codigo_unidade';

        return $this->codigoUnidade;
    }

    public function buscarPorCnpj(EntradaClienteErp $entrada): array
    {
        $this->chamadas[] = 'cnpj';

        return $this->cnpj;
    }
}

function entradaIdentificacaoCliente(
    ?string $correlacao = '11111111-1111-4111-8111-111111111111',
    ?string $cnpj = '12345678000199',
): EntradaClienteErp {
    return new EntradaClienteErp(
        'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        'erp-principal',
        'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
        'CLI-100',
        $correlacao,
        $cnpj,
        1,
        ['razao_social' => 'Cliente ERP Ltda'],
    );
}

return static function (SuiteCore $suite): void {
    $suite->adicionar('Identificação de Cliente respeita vínculo, correlação, código por unidade e CNPJ nesta ordem', static function (): void {
        $cliente = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';
        $casos = [
            ['vinculo', ['vinculo']],
            ['correlacao', ['vinculo', 'correlacao']],
            ['codigoUnidade', ['vinculo', 'correlacao', 'codigo_unidade']],
            ['cnpj', ['vinculo', 'correlacao', 'codigo_unidade', 'cnpj']],
        ];

        foreach ($casos as [$propriedade, $chamadas]) {
            $repositorio = new RepositorioIdentificadoresClienteFalso();
            $repositorio->{$propriedade} = [$cliente];
            $resultado = (new ServicoIdentificacaoCliente($repositorio))->identificar(
                entradaIdentificacaoCliente(),
            );

            igual('identificado', $resultado->situacao);
            igual($cliente, $resultado->clienteId);
            igual($chamadas[array_key_last($chamadas)], $resultado->criterio);
            igual($chamadas, $repositorio->chamadas);
            igual([], $resultado->candidatos);
        }
    });

    $suite->adicionar('Identificação retorna novo sem resultado e ambíguo sem escolher por código ou CNPJ', static function (): void {
        $repositorio = new RepositorioIdentificadoresClienteFalso();
        $servico = new ServicoIdentificacaoCliente($repositorio);
        $novo = $servico->identificar(entradaIdentificacaoCliente(null, null));
        igual('novo', $novo->situacao);
        igual(null, $novo->clienteId);
        igual([], $novo->candidatos);

        $repositorio = new RepositorioIdentificadoresClienteFalso();
        $repositorio->codigoUnidade = [
            '11111111-1111-4111-8111-111111111111',
            '22222222-2222-4222-8222-222222222222',
        ];
        $ambiguoCodigo = (new ServicoIdentificacaoCliente($repositorio))->identificar(
            entradaIdentificacaoCliente(),
        );
        igual('ambiguo', $ambiguoCodigo->situacao);
        igual('codigo_unidade', $ambiguoCodigo->criterio);
        igual(2, count($ambiguoCodigo->candidatos));
        igual(['vinculo', 'correlacao', 'codigo_unidade'], $repositorio->chamadas);

        $repositorio = new RepositorioIdentificadoresClienteFalso();
        $repositorio->cnpj = [
            '33333333-3333-4333-8333-333333333333',
            '44444444-4444-4444-8444-444444444444',
        ];
        $ambiguoCnpj = (new ServicoIdentificacaoCliente($repositorio))->identificar(
            entradaIdentificacaoCliente(),
        );
        igual('ambiguo', $ambiguoCnpj->situacao);
        igual('cnpj', $ambiguoCnpj->criterio);
        igual(2, count($ambiguoCnpj->candidatos));
    });

    $suite->adicionar('Repositório PDO isola sistema, contratante e unidade e considera somente CNPJ vigente', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco, 'Identificação');
            $clienteA = uuidPersistenciaCliente($banco);
            $clienteB = uuidPersistenciaCliente($banco);
            foreach ([[$clienteA, 'A'], [$clienteB, 'B']] as [$clienteId, $nome]) {
                inserirPersistenciaCliente($banco, 'cliente', [
                    'id' => $clienteId,
                    'contratante_id' => $ids['contratante'],
                    'situacao_padrao_id' => $ids['situacao_ativa'],
                    'nome_abreviado' => "Cliente {$nome}",
                    'razao_social' => "Cliente {$nome} Ltda",
                ]);
            }
            inserirPersistenciaCliente($banco, 'cliente_unidade', [
                'contratante_id' => $ids['contratante'],
                'cliente_id' => $clienteA,
                'unidade_id' => $ids['unidade'],
                'codigo_erp_excecao' => 'COD-COMUM',
            ]);
            inserirPersistenciaCliente($banco, 'cliente_unidade', [
                'contratante_id' => $ids['contratante'],
                'cliente_id' => $clienteB,
                'unidade_id' => $ids['outra_unidade'],
                'codigo_erp_excecao' => 'COD-COMUM',
            ]);
            $correlacao = uuidPersistenciaCliente($banco);
            inserirPersistenciaCliente($banco, 'identificador_integracao_cliente', [
                'id' => uuidPersistenciaCliente($banco),
                'contratante_id' => $ids['contratante'],
                'cliente_id' => $clienteA,
                'sistema' => 'erp-principal',
                'unidade_id' => $ids['unidade'],
                'codigo_externo' => 'EXT-A',
                'correlacao_criacao' => $correlacao,
            ]);
            inserirPersistenciaCliente($banco, 'cliente_documento', [
                'id' => uuidPersistenciaCliente($banco),
                'contratante_id' => $ids['contratante'],
                'cliente_id' => $clienteA,
                'tipo_documento_id' => $ids['tipo_documento'],
                'valor' => '12345678000199',
                'inicio_em' => '2026-01-01T00:00:00Z',
                'fim_em' => '2026-06-01T00:00:00Z',
                'origem' => 'erp',
            ]);
            inserirPersistenciaCliente($banco, 'cliente_documento', [
                'id' => uuidPersistenciaCliente($banco),
                'contratante_id' => $ids['contratante'],
                'cliente_id' => $clienteA,
                'tipo_documento_id' => $ids['tipo_documento'],
                'valor' => '98765432000100',
                'inicio_em' => '2026-06-01T00:00:00Z',
                'origem' => 'erp',
            ]);

            $repositorio = new RepositorioIdentificadoresClientePdo(
                $banco,
                static fn (): DateTimeImmutable => new DateTimeImmutable('2026-12-01T12:00:00Z'),
            );
            $servico = new ServicoIdentificacaoCliente($repositorio);

            $porVinculo = $servico->identificar(new EntradaClienteErp(
                $ids['contratante'], 'erp-principal', $ids['unidade'], 'EXT-A',
            ));
            igual($clienteA, $porVinculo->clienteId);

            $porCorrelacao = $servico->identificar(new EntradaClienteErp(
                $ids['contratante'], 'erp-principal', $ids['unidade'], 'SEM-VINCULO', $correlacao,
            ));
            igual($clienteA, $porCorrelacao->clienteId);
            igual('correlacao', $porCorrelacao->criterio);

            $porCodigo = $servico->identificar(new EntradaClienteErp(
                $ids['contratante'], 'erp-principal', $ids['unidade'], 'COD-COMUM',
            ));
            igual($clienteA, $porCodigo->clienteId);
            igual('codigo_unidade', $porCodigo->criterio);

            $porCnpjVigente = $servico->identificar(new EntradaClienteErp(
                $ids['contratante'], 'erp-principal', $ids['unidade'], 'SEM-CODIGO', null, '98.765.432/0001-00',
            ));
            igual($clienteA, $porCnpjVigente->clienteId);
            igual('cnpj', $porCnpjVigente->criterio);

            $cnpjEncerrado = $servico->identificar(new EntradaClienteErp(
                $ids['contratante'], 'erp-principal', $ids['unidade'], 'SEM-CODIGO', null, '12.345.678/0001-99',
            ));
            igual('novo', $cnpjEncerrado->situacao);
        });
    });
};
