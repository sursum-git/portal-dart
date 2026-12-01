<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Aplicacao;

use JsonException;
use RangeException;
use stdClass;

final class DecodificadorJsonCliente
{
    /** Pula strings JSON completas antes de localizar os literais numéricos. */
    private const string NUMERO = <<<'REGEX'
~"(?:[^"\\]++|\\.)*+"(*SKIP)(*F)|-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?~
REGEX;

    public static function ler(string $json): stdClass
    {
        if (!json_validate($json, 64) || !str_starts_with(ltrim($json), '{')) {
            throw new JsonException('O corpo deve ser um objeto JSON válido.');
        }
        $posicao = 0;
        while (($encontrado = preg_match(self::NUMERO, $json, $captura, PREG_OFFSET_CAPTURE, $posicao)) === 1) {
            [$literal, $inicio] = $captura[0];
            self::validarNumero($literal);
            $posicao = $inicio + strlen($literal);
        }
        if ($encontrado === false) {
            throw new JsonException('Não foi possível ler os números do corpo.');
        }
        return json_decode($json, false, 64, JSON_THROW_ON_ERROR);
    }

    private static function validarNumero(string $literal): void
    {
        $numero = json_decode($literal, flags: JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        if (is_int($numero)) {
            return;
        }
        if (!is_float($numero) || !is_finite($numero)) {
            throw new RangeException('Número JSON fora da faixa representável.');
        }
        $decimal = self::decimal($literal);
        if ($decimal !== self::decimal(json_encode($numero, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION))) {
            throw new RangeException('Número JSON perderia precisão.');
        }
        [$algarismos, $potencia] = $decimal;
        if ($potencia < 0) { return; }
        $limite = str_starts_with($algarismos, '-') ? substr((string) PHP_INT_MIN, 1) : (string) PHP_INT_MAX;
        $modulo = ltrim($algarismos, '-');
        $tamanho = strlen($modulo) + $potencia;
        if ($tamanho > strlen($limite) ||
            ($tamanho === strlen($limite) && strcmp($modulo . str_repeat('0', $potencia), $limite) > 0)) {
            throw new RangeException('Inteiro JSON fora da faixa representável.');
        }
    }

    /** Valor decimal sem zeros redundantes, como algarismos × 10 elevado à potência. */
    private static function decimal(string $literal): array
    {
        [$mantissa, $expoente] = array_pad(explode('e', strtolower($literal), 2), 2, '0');
        [$inteira, $fracao] = array_pad(explode('.', ltrim($mantissa, '-'), 2), 2, '');
        $digitos = ltrim($inteira . $fracao, '0');
        if ($digitos === '') { return ['0', 0]; }
        $exp = (int) $expoente;
        // Um expoente maior que a própria mantissa mais a faixa do double
        // não pode ser compensado sem produzir zero ou infinito.
        $limite = strlen($literal) + 400;
        if ($exp > $limite || $exp < -$limite) {
            throw new RangeException('Expoente JSON fora da faixa representável.');
        }
        $parte = rtrim($digitos, '0');
        $potencia = $exp - strlen($fracao) + strlen($digitos) - strlen($parte);
        return [str_starts_with($mantissa, '-') ? '-' . $parte : $parte, $potencia];
    }
}
