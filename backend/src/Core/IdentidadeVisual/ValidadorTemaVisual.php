<?php

declare(strict_types=1);

namespace Portal\Core\IdentidadeVisual;

use InvalidArgumentException;

final class ValidadorTemaVisual
{
    /** @var list<string> */
    private const TOKENS_OBRIGATORIOS = [
        'primaria',
        'superficie',
        'textoPrimario',
        'acaoPerigosa',
        'raioPequeno',
        'raioMedio',
        'espacamentoPequeno',
        'espacamentoMedio',
        'elevacaoCartao',
    ];

    /** @return array<string, int|float|string> */
    public function validar(array $tokens): array
    {
        $permitidos = [...self::TOKENS_OBRIGATORIOS, 'versao'];

        foreach (array_keys($tokens) as $token) {
            if (!in_array($token, $permitidos, true)) {
                throw new InvalidArgumentException(sprintf('Token visual desconhecido: %s.', $token));
            }
        }

        foreach (self::TOKENS_OBRIGATORIOS as $token) {
            if (!array_key_exists($token, $tokens)) {
                throw new InvalidArgumentException(sprintf('Token visual obrigatório ausente: %s.', $token));
            }
        }

        foreach (['primaria', 'superficie', 'textoPrimario', 'acaoPerigosa'] as $token) {
            $this->validarCor($token, $tokens[$token]);
        }

        $this->validarNumero('raioPequeno', $tokens['raioPequeno'], 0, 64);
        $this->validarNumero('raioMedio', $tokens['raioMedio'], 0, 64);
        $this->validarNumero('espacamentoPequeno', $tokens['espacamentoPequeno'], 0, 128);
        $this->validarNumero('espacamentoMedio', $tokens['espacamentoMedio'], 0, 128);
        $this->validarNumero('elevacaoCartao', $tokens['elevacaoCartao'], 0, 24);

        if ($tokens['raioMedio'] < $tokens['raioPequeno']) {
            throw new InvalidArgumentException('raioMedio não pode ser menor que raioPequeno.');
        }

        if ($tokens['espacamentoMedio'] < $tokens['espacamentoPequeno']) {
            throw new InvalidArgumentException('espacamentoMedio não pode ser menor que espacamentoPequeno.');
        }

        if (isset($tokens['versao']) && (!is_int($tokens['versao']) || $tokens['versao'] < 1)) {
            throw new InvalidArgumentException('versao deve ser um inteiro positivo.');
        }

        if ($this->contraste($tokens['textoPrimario'], $tokens['superficie']) < 4.5) {
            throw new InvalidArgumentException('Contraste insuficiente entre textoPrimario e superficie.');
        }

        return $tokens;
    }

    private function validarCor(string $token, mixed $valor): void
    {
        if (!is_string($valor) || preg_match('/^#[0-9a-fA-F]{6}$/', $valor) !== 1) {
            throw new InvalidArgumentException(sprintf('%s deve ser uma cor hexadecimal no formato #RRGGBB.', $token));
        }
    }

    private function validarNumero(string $token, mixed $valor, float $minimo, float $maximo): void
    {
        if (!is_int($valor) && !is_float($valor)) {
            throw new InvalidArgumentException(sprintf('%s deve ser numérico.', $token));
        }

        if ($valor < $minimo || $valor > $maximo) {
            throw new InvalidArgumentException(sprintf('%s deve estar entre %s e %s.', $token, $minimo, $maximo));
        }
    }

    private function contraste(string $primeiraCor, string $segundaCor): float
    {
        $primeiraLuminancia = $this->luminancia($primeiraCor);
        $segundaLuminancia = $this->luminancia($segundaCor);

        return (max($primeiraLuminancia, $segundaLuminancia) + 0.05)
            / (min($primeiraLuminancia, $segundaLuminancia) + 0.05);
    }

    private function luminancia(string $cor): float
    {
        $componentes = [
            hexdec(substr($cor, 1, 2)),
            hexdec(substr($cor, 3, 2)),
            hexdec(substr($cor, 5, 2)),
        ];
        $linearizados = array_map(static function (int $componente): float {
            $canal = $componente / 255;

            return $canal <= 0.04045
                ? $canal / 12.92
                : (($canal + 0.055) / 1.055) ** 2.4;
        }, $componentes);

        return ($linearizados[0] * 0.2126) + ($linearizados[1] * 0.7152) + ($linearizados[2] * 0.0722);
    }
}
