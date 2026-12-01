<?php

declare(strict_types=1);

namespace Testes\Arquitetura;

use PHPUnit\Framework\TestCase;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class MaterialFlutterTest extends TestCase
{
    public function testDartUsaMaterialIndependenteDoSdk(): void
    {
        $raiz = dirname(__DIR__, 3);
        $diretoriosIgnorados = ['build', 'node_modules', 'outputs', 'vendor', 'vendor-local', 'work'];
        $arquivos = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($raiz, RecursiveDirectoryIterator::SKIP_DOTS),
            static fn (SplFileInfo $arquivo): bool => !$arquivo->isLink() && (
                !$arquivo->isDir() || (
                    !str_starts_with($arquivo->getFilename(), '.')
                    && !in_array($arquivo->getFilename(), $diretoriosIgnorados, true)
                )
            ),
        ));
        $problemas = [];
        $projetosMaterial = [];

        foreach ($arquivos as $arquivo) {
            $caminho = $arquivo->getPathname();
            if ($arquivo->getFilename() === 'pubspec.yaml') {
                $pubspec = (string) file_get_contents($caminho);
                if (preg_match('/^[ \t]+uses-material-design:[ \t]*true[ \t]*(?:#[^\r\n]*)?\r?$/m', $pubspec)) {
                    $projetosMaterial[$caminho] = true;
                }
                continue;
            }

            if ($arquivo->getExtension() !== 'dart') {
                continue;
            }

            $dart = (string) file_get_contents($caminho);
            $usaLegado = preg_match('~^[ \t]*(?:import|export)\b[^;]*[\'"]package:flutter/material\.dart[\'"]~m', $dart);
            $usaMaterial = preg_match('~^[ \t]*(?:import|export)\b[^;]*[\'"]package:material_ui/[^\'"]+[\'"]~m', $dart);
            if ($usaLegado) {
                $problemas[] = self::caminhoRelativo($caminho, $raiz) . ' usa package:flutter/material.dart.';
            }

            if ($usaLegado || $usaMaterial) {
                $pasta = $arquivo->getPath();
                while ($pasta !== $raiz && !is_file($pasta . '/pubspec.yaml')) {
                    $pasta = dirname($pasta);
                }

                $pubspec = $pasta . DIRECTORY_SEPARATOR . 'pubspec.yaml';
                if (is_file($pubspec)) {
                    $projetosMaterial[$pubspec] = true;
                } else {
                    $problemas[] = self::caminhoRelativo($caminho, $raiz) . ' usa Material sem pubspec.yaml.';
                }
            }
        }

        foreach (array_keys($projetosMaterial) as $caminho) {
            $pubspec = (string) file_get_contents($caminho);
            preg_match('/^dependencies:[ \t]*(?:#[^\r\n]*)?\R(.*?)(?=^[^ \t\r\n#]|\z)/ms', $pubspec, $bloco);
            if (!preg_match('/^ {2}material_ui:[ \t]*(?:\^1\.1\.0|"\^1\.1\.0"|\'\^1\.1\.0\')[ \t]*(?:#[^\r\n]*)?\r?$/m', $bloco[1] ?? '')) {
                $problemas[] = self::caminhoRelativo($caminho, $raiz) . ' deve declarar material_ui: ^1.1.0 em dependencies.';
            }
        }

        sort($problemas);
        self::assertSame([], $problemas, implode("\n", $problemas));
    }

    private static function caminhoRelativo(string $caminho, string $raiz): string
    {
        return str_replace('\\', '/', substr($caminho, strlen($raiz) + 1));
    }
}
