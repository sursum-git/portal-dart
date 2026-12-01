<?php

declare(strict_types=1);

namespace Portal\Core\Comunicacao;

final class ServicoAlertas
{
    /** @var array<string, CanalNotificacao> */
    private array $canais = [];
    /** @var array<string, list<string>> */
    private array $politicas = [];

    /** @param list<CanalNotificacao> $canais */
    public function __construct(array $canais)
    {
        foreach ($canais as $canal) {
            $this->canais[$canal->codigo()] = $canal;
        }
    }

    /** @param list<string> $canais */
    public function configurar(string $contratanteId, string $criticidade, array $canais): void
    {
        foreach ($canais as $codigo) {
            if (!isset($this->canais[$codigo])) {
                throw new \InvalidArgumentException("Canal {$codigo} não registrado.");
            }
        }
        $this->politicas[$contratanteId . '|' . $criticidade] = array_values(array_unique($canais));
    }

    public function emitir(string $contratanteId, string $criticidade, string $mensagem, string $correlacao): void
    {
        foreach ($this->politicas[$contratanteId . '|' . $criticidade] ?? [] as $codigo) {
            $this->canais[$codigo]->enviar($contratanteId, $criticidade, $mensagem, $correlacao);
        }
    }
}

