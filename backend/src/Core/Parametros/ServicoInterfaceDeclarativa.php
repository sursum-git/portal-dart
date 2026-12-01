<?php

declare(strict_types=1);

namespace Portal\Core\Parametros;

final class ServicoInterfaceDeclarativa
{
    /** @var array<string, list<VersaoInterfaceDeclarativa>> */
    private array $versoes = [];
    /** @var list<string> */
    private array $componentesPermitidos = ['texto', 'numero', 'data', 'selecao', 'alternancia', 'grupo', 'acao'];

    /** @param array<string, mixed> $configuracao */
    public function publicar(string $contratanteId, string $codigo, array $configuracao): VersaoInterfaceDeclarativa
    {
        $this->validar($configuracao);
        $chave = $contratanteId . '|' . $codigo;
        $numero = count($this->versoes[$chave] ?? []) + 1;
        $versao = new VersaoInterfaceDeclarativa($contratanteId, $codigo, $numero, $configuracao);
        $this->versoes[$chave][] = $versao;
        return $versao;
    }

    public function reverter(string $contratanteId, string $codigo, int $numero): VersaoInterfaceDeclarativa
    {
        $chave = $contratanteId . '|' . $codigo;
        $origem = $this->versoes[$chave][$numero - 1] ?? throw new \InvalidArgumentException('Versão inexistente.');
        $nova = new VersaoInterfaceDeclarativa(
            $contratanteId,
            $codigo,
            count($this->versoes[$chave]) + 1,
            $origem->configuracao,
            $numero,
        );
        $this->versoes[$chave][] = $nova;
        return $nova;
    }

    /** @param array<string, mixed> $configuracao */
    private function validar(array $configuracao): void
    {
        if (!is_string($configuracao['titulo'] ?? null) || !is_array($configuracao['componentes'] ?? null)) {
            throw new \InvalidArgumentException('Interface deve conter título e componentes.');
        }

        foreach ($configuracao['componentes'] as $componente) {
            if (!is_array($componente)
                || !is_string($componente['tipo'] ?? null)
                || !in_array($componente['tipo'], $this->componentesPermitidos, true)) {
                throw new \InvalidArgumentException('Componente não permitido.');
            }
            $this->rejeitarCodigo($componente);
        }
    }

    /** @param array<array-key, mixed> $valor */
    private function rejeitarCodigo(array $valor): void
    {
        foreach ($valor as $chave => $conteudo) {
            $nome = strtolower((string) $chave);
            if (in_array($nome, ['codigo', 'script', 'javascript', 'html'], true) || str_starts_with($nome, 'on')) {
                throw new \InvalidArgumentException('Código remoto não é permitido.');
            }
            if (is_array($conteudo)) {
                $this->rejeitarCodigo($conteudo);
            }
        }
    }
}

