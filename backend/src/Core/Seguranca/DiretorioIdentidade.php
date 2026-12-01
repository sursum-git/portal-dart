<?php

declare(strict_types=1);

namespace Portal\Core\Seguranca;

final class DiretorioIdentidade
{
    /** @var array<string, string> */
    private array $contratantes = [];
    /** @var array<string, array{contratante: string, nome: string, superior: ?string}> */
    private array $unidades = [];
    /** @var array<string, array{contratante: string, nome: string, grupos: list<string>, unidades: list<string>, versao: int}> */
    private array $usuarios = [];
    /** @var array<string, array{contratante: string, nome: string, permissoes: list<Permissao>}> */
    private array $grupos = [];

    public function criarContratante(string $id, string $nome): void
    {
        $this->exigirNovo($this->contratantes, $id);
        $this->contratantes[$id] = $nome;
    }

    public function criarUnidade(string $id, string $contratanteId, string $nome, ?string $superiorId): void
    {
        $this->exigirContratante($contratanteId);
        $this->exigirNovo($this->unidades, $id);

        if ($superiorId !== null && (($this->unidades[$superiorId]['contratante'] ?? null) !== $contratanteId)) {
            throw new \InvalidArgumentException('Unidade superior não pertence ao contratante.');
        }

        $this->unidades[$id] = ['contratante' => $contratanteId, 'nome' => $nome, 'superior' => $superiorId];
    }

    public function criarGrupo(string $id, string $contratanteId, string $nome): void
    {
        $this->exigirContratante($contratanteId);
        $this->exigirNovo($this->grupos, $id);
        $this->grupos[$id] = ['contratante' => $contratanteId, 'nome' => $nome, 'permissoes' => []];
    }

    public function adicionarPermissao(string $grupoId, Permissao $permissao): void
    {
        $grupo = &$this->grupo($grupoId);
        $grupo['permissoes'][] = $permissao;
        $this->incrementarUsuariosDoGrupo($grupoId);
    }

    public function removerPermissao(string $grupoId, string $recurso, string $operacao, ?string $unidadeId): void
    {
        $grupo = &$this->grupo($grupoId);
        $grupo['permissoes'] = array_values(array_filter(
            $grupo['permissoes'],
            static fn (Permissao $permissao): bool => !(
                $permissao->recurso === $recurso
                && $permissao->operacao === $operacao
                && $permissao->unidadeId === $unidadeId
            ),
        ));
        $this->incrementarUsuariosDoGrupo($grupoId);
    }

    public function criarUsuario(string $id, string $contratanteId, string $nome): void
    {
        $this->exigirContratante($contratanteId);
        $this->exigirNovo($this->usuarios, $id);
        $this->usuarios[$id] = [
            'contratante' => $contratanteId,
            'nome' => $nome,
            'grupos' => [],
            'unidades' => [],
            'versao' => 1,
        ];
    }

    public function vincularGrupo(string $usuarioId, string $grupoId): void
    {
        $usuario = &$this->usuario($usuarioId);
        $grupo = $this->grupo($grupoId);
        $this->exigirMesmoContratante($usuario['contratante'], $grupo['contratante']);

        if (!in_array($grupoId, $usuario['grupos'], true)) {
            $usuario['grupos'][] = $grupoId;
            $usuario['versao']++;
        }
    }

    public function concederUnidade(string $usuarioId, string $unidadeId): void
    {
        $usuario = &$this->usuario($usuarioId);
        $unidade = $this->unidades[$unidadeId] ?? throw new \InvalidArgumentException('Unidade inexistente.');
        $this->exigirMesmoContratante($usuario['contratante'], $unidade['contratante']);

        if (!in_array($unidadeId, $usuario['unidades'], true)) {
            $usuario['unidades'][] = $unidadeId;
            $usuario['versao']++;
        }
    }

    public function contextoDoUsuario(string $usuarioId): ContextoAcesso
    {
        $usuario = $this->usuario($usuarioId);
        $permissoes = [];

        foreach ($usuario['grupos'] as $grupoId) {
            array_push($permissoes, ...$this->grupos[$grupoId]['permissoes']);
        }

        return new ContextoAcesso(
            $usuarioId,
            $usuario['contratante'],
            $usuario['unidades'],
            $permissoes,
            $usuario['versao'],
        );
    }

    /** @param array<string, mixed> $colecao */
    private function exigirNovo(array $colecao, string $id): void
    {
        if ($id === '' || array_key_exists($id, $colecao)) {
            throw new \InvalidArgumentException('Identificador vazio ou duplicado.');
        }
    }

    private function exigirContratante(string $id): void
    {
        if (!isset($this->contratantes[$id])) {
            throw new \InvalidArgumentException('Contratante inexistente.');
        }
    }

    private function exigirMesmoContratante(string $primeiro, string $segundo): void
    {
        if ($primeiro !== $segundo) {
            throw new \InvalidArgumentException('Vínculo entre contratantes não permitido.');
        }
    }

    /** @return array{contratante: string, nome: string, grupos: list<string>, unidades: list<string>, versao: int} */
    private function &usuario(string $id): array
    {
        if (!isset($this->usuarios[$id])) {
            throw new \InvalidArgumentException('Usuário inexistente.');
        }

        return $this->usuarios[$id];
    }

    /** @return array{contratante: string, nome: string, permissoes: list<Permissao>} */
    private function &grupo(string $id): array
    {
        if (!isset($this->grupos[$id])) {
            throw new \InvalidArgumentException('Grupo inexistente.');
        }

        return $this->grupos[$id];
    }

    private function incrementarUsuariosDoGrupo(string $grupoId): void
    {
        foreach ($this->usuarios as &$usuario) {
            if (in_array($grupoId, $usuario['grupos'], true)) {
                $usuario['versao']++;
            }
        }
        unset($usuario);
    }
}

