<?php

declare(strict_types=1);

namespace Portal\Core\Observabilidade;

final class GeradorCorrelacao
{
    public function gerar(): string
    {
        $milissegundos = (int) floor(microtime(true) * 1000);
        $tempo = str_pad(dechex($milissegundos), 12, '0', STR_PAD_LEFT);
        $aleatorio = bin2hex(random_bytes(10));
        $variante = dechex((hexdec($aleatorio[3]) & 0x03) | 0x08);

        $hexadecimal = $tempo
            . '7'
            . substr($aleatorio, 0, 3)
            . $variante
            . substr($aleatorio, 4, 3)
            . substr($aleatorio, 7, 12);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hexadecimal, 0, 8),
            substr($hexadecimal, 8, 4),
            substr($hexadecimal, 12, 4),
            substr($hexadecimal, 16, 4),
            substr($hexadecimal, 20, 12),
        );
    }
}
