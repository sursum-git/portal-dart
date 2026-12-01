<?php

declare(strict_types=1);

use Portal\Core\Diagnostico\ControladorCapacidadesCore;

return static function (SuiteCore $suite): void {
    $suite->adicionar('Integração expõe as Fases 0 a 7 para validação conjunta', static function (): void {
        $resposta = (new ControladorCapacidadesCore())->consultar('corr-core');
        igual('corr-core', $resposta['correlacao']);
        igual(range(0, 7), array_column($resposta['fases'], 'numero'));
        igual(array_fill(0, 8, 'pronta_tecnicamente'), array_column($resposta['fases'], 'situacaoTecnica'));
        igual(
            array_fill(0, 8, 'aguardando_validacao_conjunta'),
            array_column($resposta['fases'], 'validacaoHumana'),
        );
        igual('adiada_para_fase_8', $resposta['migracaoComercial']);
    });

};

