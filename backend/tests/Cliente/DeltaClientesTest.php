<?php

declare(strict_types=1);

return static function (SuiteCore $suite): void {
    $suite->adicionar('Delta do cadastro devolve alterações da projeção e tombstones a partir do cursor autenticado', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            [, $id] = cenarioServicoCliente($banco, $ids);
            $http = prepararControladorHttpCliente($banco, $ids);
            $ler = static fn (int $cursor) => chamarApiRevisao($banco, $http, 'GET', '/delta',
                ['unidadeId' => $ids['unidade'], 'cursor' => $cursor]);
            $inicial = $ler(0);
            igual(200, $inicial->status);
            igual(0, $inicial->corpo['cursorBase']);
            igual([$id], array_column($inicial->corpo['alteracoes'], 'registroId'));
            $cursor = $inicial->corpo['cursor'];
            verdadeiro($cursor > 0);
            igual([], $ler($cursor)->corpo['alteracoes']);

            $banco->prepare('UPDATE cliente_unidade SET codigo_erp_excecao = ? WHERE cliente_id = ?')
                ->execute(['FILIAL', $id]);
            $editado = $ler($cursor);
            igual(200, $editado->status);
            igual('FILIAL', $editado->corpo['alteracoes'][0]['dados']['unidades'][0]['codigoErpExcecao']);
            $outro = prepararPersistenciaCliente($banco, 'Outro escopo');
            $outroHttp = prepararControladorHttpCliente($banco, $outro);
            $fora = chamarApiRevisao($banco, $outroHttp, 'GET', '/delta',
                ['unidadeId' => $outro['unidade'], 'cursor' => $cursor]);
            igual(422, $fora->status);
            $banco->prepare('DELETE FROM cliente_unidade WHERE cliente_id = ?')->execute([$id]);
            $banco->prepare('DELETE FROM cliente WHERE id = ?')->execute([$id]);
            $fim = $ler($editado->corpo['cursor']);
            igual(200, $fim->status);
            igual([$id], array_column($fim->corpo['alteracoes'], 'registroId'));
            igual(true, $fim->corpo['alteracoes'][0]['excluido']);
            igual([], $fim->corpo['alteracoes'][0]['dados']);
        });
    });
};
