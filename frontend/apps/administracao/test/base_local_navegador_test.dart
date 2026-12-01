@TestOn('browser')
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:sincronizacao_offline/sincronizacao_offline.dart';
import '../lib/clientes/criar_base_local.dart';

void main() {
  test('IndexedDB confirma a transação antes de reabrir registro, fila e cursor', () async {
    final escopo = 'navegador-${DateTime.now().microsecondsSinceEpoch}';
    Future<BaseLocal> abrir() async => await Function.apply(criarBaseLocalClientes, [escopo]) as BaseLocal;
    final primeira = await abrir();
    final dynamic transacional = primeira;
    await transacional.transacionar(() {
      primeira.salvar(const RegistroLocal(entidade: 'cliente', id: 'a', versao: 2, dados: {'valor': 'durável'}));
      (primeira as ArmazenamentoOperacoesOffline).salvarOperacao(const OperacaoLocal(
        id: 'op', entidade: 'cliente', registroId: 'a', tipo: TipoOperacaoLocal.alterar, versaoBase: 2, dados: {}));
      primeira.atualizarCursor(17);
    });
    await transacional.fechar();
    final segunda = await abrir();
    expect(segunda.obter('cliente', 'a')!.dados['valor'], 'durável');
    expect(segunda.cursor, 17);
    expect((segunda as ArmazenamentoOperacoesOffline).listarOperacoes().single.id, 'op');
    await (segunda as dynamic).fechar();
  });
}
