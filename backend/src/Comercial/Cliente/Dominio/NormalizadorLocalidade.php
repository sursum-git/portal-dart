<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

use InvalidArgumentException;
use Normalizer;

final class NormalizadorLocalidade
{
    public static function normalizar(string $nome): string
    {
        if (preg_match('//u', $nome) !== 1) {
            throw new InvalidArgumentException('O nome da localidade deve estar em UTF-8.');
        }

        if (class_exists(Normalizer::class)) {
            $decomposto = Normalizer::normalize($nome, Normalizer::FORM_D);
            $semAcentos = self::removerMarcasLatinas($decomposto);
            $recomposto = Normalizer::normalize($semAcentos, Normalizer::FORM_C);
            $minusculo = transliterator_transliterate('Any-Lower', $recomposto);
        } else {
            // Caminho portátil para topônimos portugueses em ambientes sem ICU.
            $minusculo = strtr(mb_strtolower(self::removerMarcasLatinas($nome), 'UTF-8'), [
                'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a',
                'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
                'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n',
                'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
                'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'ÿ' => 'y',
            ]);
        }

        return trim(preg_replace('/\s+/u', ' ', $minusculo));
    }

    private static function removerMarcasLatinas(string $nome): string
    {
        return preg_replace('/(\p{Latin})\p{M}+/u', '$1', $nome);
    }
}
