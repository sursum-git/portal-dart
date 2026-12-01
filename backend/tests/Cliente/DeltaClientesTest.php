<?php

declare(strict_types=1);

return static function (SuiteCore $suite): void {
    $suite->adicionar('Revogar vínculo do core emite tombstone sem apagar o cadastro mestre', static function (): void {
        testarPersistenciaCliente(static function (PDO $banco): void {
            $ids = prepararPersistenciaCliente($banco);
            [, $id] = cenarioServicoCliente($banco, $ids);
            $http = prepararControladorHttpCliente($banco, $ids);
            $vinculo = ['contratante_id' => $ids['contratante'], 'entidade' => 'cliente', 'registro_id' => $id];
            inserirPersistenciaCliente($banco, 'registro_sincronizacao', $vinculo + ['versao' => 1, 'dados' => '{}']);
            inserirPersistenciaCliente($banco, 'escopo_sincronizacao_usuario', $vinculo + ['usuario_id' => $ids['usuario']]);
            $ler = static fn (int $cursor) => chamarApiRevisao($banco, $http, 'GET', '/delta',
                ['unidadeId' => $ids['unidade'], 'cursor' => $cursor]);
            $primeiro = $ler(0);
            igual([$id], array_column($primeiro->corpo['alteracoes'], 'registroId'));
            $banco->prepare('DELETE FROM escopo_sincronizacao_usuario WHERE contratante_id = ? AND usuario_id = ? AND registro_id = ?')
                ->execute([$ids['contratante'], $ids['usuario'], $id]);
            $revogado = $ler($primeiro->corpo['cursor']);
            igual([$id], array_column($revogado->corpo['alteracoes'], 'registroId'));
            igual(true, $revogado->corpo['alteracoes'][0]['excluido']);
            igual([], $ler(0)->corpo['alteracoes']);
            igual(200, chamarApiRevisao($banco, $http, 'GET', '/' . $id, ['unidadeId' => $ids['unidade']])->status);
        });
    });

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
