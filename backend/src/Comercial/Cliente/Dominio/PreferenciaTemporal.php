<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/** Períodos semiabertos ordenados, em UTC, com precisão de microssegundos. */
final class PreferenciaTemporal
{
    public static function data(DateTimeImmutable|string $valor): string
    {
        $data = is_string($valor) ? new DateTimeImmutable($valor) : $valor;
        return $data->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.uP');
    }

    public static function doVinculo(array $vinculo, string $marca, DateTimeImmutable $inicio, ?DateTimeImmutable $fim): array
    {
        $de = self::data($inicio);
        $ate = $fim === null ? null : self::data($fim);
        if (!array_key_exists('periodosPreferencia', $vinculo)) {
            return $vinculo[$marca] ? [['inicioEm' => $de, 'fimEm' => $ate]] : [];
        }
        $periodos = [];
        foreach ($vinculo['periodosPreferencia'] as $p) {
            if (!isset($p['inicioEm']) || !array_key_exists('fimEm', $p)) {
                throw new InvalidArgumentException('Período de preferência inválido.');
            }
            $a = self::data($p['inicioEm']);
            $b = $p['fimEm'] === null ? null : self::data($p['fimEm']);
            if ($a < $de || ($b !== null && $b <= $a) || ($ate !== null && ($b === null || $b > $ate))) {
                throw new InvalidArgumentException('A preferência deve estar contida na vigência do titular.');
            }
            $periodos[] = ['inicioEm' => $a, 'fimEm' => $b];
        }
        return self::unir($periodos);
    }

    public static function contem(array $periodos, DateTimeImmutable $momento): bool
    {
        $instante = self::data($momento);
        foreach ($periodos as $p) {
            if ($p['inicioEm'] <= $instante && ($p['fimEm'] === null || $instante < $p['fimEm'])) {
                return true;
            }
        }
        return false;
    }

    /** Altera exclusivamente [de, até), preservando a história e as escolhas posteriores. */
    public static function alterar(array $periodos, bool $selecionado, DateTimeImmutable $de, ?DateTimeImmutable $ate): array
    {
        $a = self::data($de);
        $b = $ate === null ? null : self::data($ate);
        $resultado = [];
        foreach ($periodos as $p) {
            if (($b !== null && $p['inicioEm'] >= $b) || ($p['fimEm'] !== null && $p['fimEm'] <= $a)) {
                $resultado[] = $p;
                continue;
            }
            if ($p['inicioEm'] < $a) {
                $resultado[] = ['inicioEm' => $p['inicioEm'], 'fimEm' => $a];
            }
            if ($b !== null && ($p['fimEm'] === null || $b < $p['fimEm'])) {
                $resultado[] = ['inicioEm' => $b, 'fimEm' => $p['fimEm']];
            }
        }
        if ($selecionado) {
            $resultado[] = ['inicioEm' => $a, 'fimEm' => $b];
        }
        return self::unir($resultado);
    }

    /** Alterações cadastrais de tipos transportam as preferências existentes. */
    public static function preservarNaCorrecao(ContatoCliente|EnderecoCliente $titular, array $dados): array
    {
        if (!array_key_exists('tipos', $dados)) {
            return $dados;
        }
        $contato = $titular instanceof ContatoCliente;
        $marca = $contato ? 'principal' : 'padrao';
        $id = static fn (array $tipo): string => strtolower($contato ? $tipo['tipo']->id : $tipo['tipoId']);
        $existentes = [];
        foreach ($titular->tipos as $tipo) {
            $existentes[$id($tipo)] = $tipo;
        }
        foreach ($dados['tipos'] as &$tipo) {
            $chave = $id($tipo);
            $anterior = $existentes[$chave] ?? null;
            if (($tipo[$marca] ?? null) !== ($anterior[$marca] ?? false)) {
                throw new InvalidArgumentException('Use a operação de preferência para escolher o início da alteração.');
            }
            $tipo['periodosPreferencia'] = $titular->periodosPreferencia($chave);
            unset($existentes[$chave]);
        }
        foreach ($existentes as $chave => $tipo) {
            if ($titular->periodosPreferencia($chave) !== []) {
                throw new InvalidArgumentException('O tipo possui histórico de preferência.');
            }
        }
        return $dados;
    }

    /** A promoção termina no fim do alvo ou no próximo início de preferência já programado. */
    public static function fimDaEscolha(array $registros, string $tipoId, DateTimeImmutable $momento, ?DateTimeImmutable $fim): ?DateTimeImmutable
    {
        foreach ($registros as $registro) {
            foreach ($registro->periodosPreferencia($tipoId) as $p) {
                $inicio = new DateTimeImmutable($p['inicioEm']);
                if ($inicio > $momento && ($fim === null || $inicio < $fim)) {
                    $fim = $inicio;
                }
            }
        }
        return $fim;
    }

    private static function unir(array $periodos): array
    {
        usort($periodos, static fn ($a, $b) => strcmp($a['inicioEm'], $b['inicioEm']));
        $resultado = [];
        foreach ($periodos as $p) {
            $i = array_key_last($resultado);
            if ($i === null || ($resultado[$i]['fimEm'] !== null && $resultado[$i]['fimEm'] < $p['inicioEm'])) {
                $resultado[] = $p;
            } elseif ($resultado[$i]['fimEm'] !== null && ($p['fimEm'] === null || $resultado[$i]['fimEm'] < $p['fimEm'])) {
                $resultado[$i]['fimEm'] = $p['fimEm'];
            }
        }
        return $resultado;
    }
}
