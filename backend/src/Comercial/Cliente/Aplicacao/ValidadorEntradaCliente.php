<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Aplicacao;

use InvalidArgumentException;

/** Valida os tipos do JSON antes de construir objetos ou consultar o banco. */
final class ValidadorEntradaCliente
{
    public static function corpo(array $dados): void
    {
        foreach (['versao', 'semNumero', 'cepGenerico', 'ativo', 'enviar_com_mascara'] as $campo) {
            if (!array_key_exists($campo, $dados)) { continue; }
            if ($campo === 'versao' ? !is_int($dados[$campo]) : !is_bool($dados[$campo])) {
                throw new InvalidArgumentException("Tipo inválido para {$campo}.");
            }
        }
        if (($dados['semNumero'] ?? false) === true && isset($dados['numero'])) {
            throw new InvalidArgumentException('Endereço sem número não pode informar número.');
        }
        if (is_string($dados['numero'] ?? null) && trim($dados['numero']) === '') {
            throw new InvalidArgumentException('Use nulo para um endereço sem número.');
        }
        foreach (['latitude', 'longitude'] as $campo) {
            if (isset($dados[$campo]) && !is_int($dados[$campo]) && !is_float($dados[$campo])) {
                throw new InvalidArgumentException("{$campo} deve ser um número JSON.");
            }
        }
        foreach (['id', 'unidadeId', 'paisId', 'tipoDocumentoId', 'tipoId', 'situacaoPadraoId',
                  'estadoId', 'cidadeId', 'bairroId', 'situacaoExcecaoId', 'pais_id', 'estado_id', 'cidade_id'] as $campo) {
            if (!array_key_exists($campo, $dados)) { continue; }
            if ($dados[$campo] === null && in_array($campo, ['estadoId', 'cidadeId', 'bairroId', 'situacaoExcecaoId'], true)) { continue; }
            self::uuid($dados[$campo], $campo);
        }
        foreach (['nomeAbreviado', 'razaoSocial', 'logradouro', 'origem', 'meio', 'valor',
                  'nome', 'codigo', 'comportamento'] as $campo) {
            if (array_key_exists($campo, $dados) && (!is_string($dados[$campo]) || trim($dados[$campo]) === '')) {
                throw new InvalidArgumentException("{$campo} deve conter texto.");
            }
        }
        foreach (['numero', 'complemento', 'cep', 'codigoErpPadrao', 'codigoErpExcecao', 'mascara', 'valor_padrao', 'codigo_ibge'] as $campo) {
            if (isset($dados[$campo]) && !is_string($dados[$campo])) {
                throw new InvalidArgumentException("{$campo} deve ser texto ou nulo.");
            }
        }
        foreach (['inicioEm', 'fimEm', 'momento'] as $campo) {
            if (!array_key_exists($campo, $dados) || ($campo === 'fimEm' && $dados[$campo] === null)) { continue; }
            $valor = $dados[$campo];
            if (!is_string($valor)
                || !preg_match('/^\d{4}-\d{2}-\d{2}T(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/iD', $valor)
                || date_parse($valor)['warning_count'] || date_parse($valor)['error_count']) {
                throw new InvalidArgumentException("{$campo} deve conter data e hora com fuso.");
            }
        }
        foreach (['tipos' => ['tipoId', 'padrao'], 'finalidades' => ['tipoContatoId', 'principal'],
                  'aplicativosComunicacaoIds' => []] as $campo => $chaves) {
            if (!array_key_exists($campo, $dados)) { continue; }
            if (!is_array($dados[$campo]) || !array_is_list($dados[$campo])) {
                throw new InvalidArgumentException("{$campo} deve ser uma lista.");
            }
            foreach ($dados[$campo] as $item) {
                if ($chaves === []) {
                    self::uuid($item, $campo);
                    continue;
                }
                [$id, $indicador] = $chaves;
                if (!is_array($item) || array_diff(array_keys($item), $chaves) !== []
                    || (array_key_exists($indicador, $item) && !is_bool($item[$indicador]))) {
                    throw new InvalidArgumentException("Vínculo inválido em {$campo}.");
                }
                self::uuid($item[$id] ?? null, $id);
            }
        }
    }

    public static function uuid(mixed $valor, string $campo): string
    {
        if (!is_string($valor) || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/iD', $valor)) {
            throw new InvalidArgumentException("{$campo} deve ser um UUID.");
        }
        return strtolower($valor);
    }
}
