<?php

declare(strict_types=1);

namespace Portal\Comercial\Cliente\Dominio;

final class NormalizadorLocalidade
{
    private \Transliterator $transliterador;

    public function __construct()
    {
        if (!class_exists(\Normalizer::class) || !class_exists(\Transliterator::class)) {
            throw new \RuntimeException('A extensão intl é obrigatória para normalizar localidades.');
        }

        $transliterador = \Transliterator::create('NFD; [:Nonspacing Mark:] Remove; NFC; Lower()');
        if (!$transliterador instanceof \Transliterator) {
            throw new \RuntimeException('Não foi possível preparar a normalização Unicode de localidades.');
        }
        $this->transliterador = $transliterador;
    }

    public function normalizar(string $nome): string
    {
        $nome = preg_replace('/^[\p{Z}\s]+|[\p{Z}\s]+$/u', '', $nome) ?? '';
        $nome = preg_replace('/[\p{Z}\s]+/u', ' ', $nome) ?? '';
        if ($nome === '') {
            throw new \InvalidArgumentException('Nome da localidade é obrigatório.');
        }

        $decomposto = \Normalizer::normalize($nome, \Normalizer::FORM_D);
        if (!is_string($decomposto)) {
            throw new \InvalidArgumentException('Nome da localidade não contém Unicode válido.');
        }
        $normalizado = $this->transliterador->transliterate($decomposto);
        $normalizado = \Normalizer::normalize($normalizado, \Normalizer::FORM_C);
        if (!is_string($normalizado) || $normalizado === '') {
            throw new \InvalidArgumentException('Nome da localidade não pôde ser normalizado.');
        }

        return $normalizado;
    }
}
