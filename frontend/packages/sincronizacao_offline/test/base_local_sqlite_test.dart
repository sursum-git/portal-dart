import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:sincronizacao_offline/sincronizacao_offline.dart';

void main() {
  test('BaseLocalSqlite preserva registros, cursor e fila após reabrir', () {
    final pasta = Directory.systemTemp.createTempSync('portal-sqlite-');
    final caminho = '${pasta.path}/offline.db';
    addTearDown(() => pasta.deleteSync(recursive: true));

    final primeira = BaseLocalSqlite.abrir(caminho);
    primeira.salvar(
      const RegistroLocal(
        entidade: 'cliente',
        id: 'cli-1',
        versao: 3,
        dados: {'nomeAbreviado': 'Alfa'},
      ),
    );
    primeira.atualizarCursor(18);
    final fila = FilaOperacoesOffline(armazenamento: primeira);
    fila.adicionar(
      const OperacaoLocal(
        id: 'op-1',
        entidade: 'cliente',
        registroId: 'cli-1',
        tipo: TipoOperacaoLocal.alterar,
        versaoBase: 3,
        dados: {'nomeAbreviado': 'Alfa 2'},
      ),
    );
    primeira.fechar();

    final segunda = BaseLocalSqlite.abrir(caminho);
    addTearDown(segunda.fechar);
    final filaReaberta = FilaOperacoesOffline(armazenamento: segunda);

    expect(segunda.cursor, 18);
    expect(segunda.obter('cliente', 'cli-1')?.dados['nomeAbreviado'], 'Alfa');
    expect(segunda.listar('cliente'), hasLength(1));
    expect(filaReaberta.pendentes.single.id, 'op-1');
    filaReaberta.confirmar('op-1');
    expect(filaReaberta.pendentes, isEmpty);
  });
}
