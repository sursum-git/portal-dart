import 'package:flutter_test/flutter_test.dart';
import 'package:sincronizacao_offline/sincronizacao_offline.dart';

void main() {
  test('fila mantém UUID e não duplica operação reenviada', () {
    final fila = FilaOperacoesOffline();
    final operacao = OperacaoLocal.nova(
      entidade: 'configuracao_core',
      registroId: 'cfg1',
      tipo: TipoOperacaoLocal.alterar,
      versaoBase: 1,
      dados: {'valor': 20},
    );

    expect(
      operacao.id,
      matches(
        RegExp(
          r'^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$',
        ),
      ),
    );
    fila.adicionar(operacao);
    fila.adicionar(operacao);
    expect(fila.pendentes, hasLength(1));
    fila.confirmar(operacao.id);
    expect(fila.pendentes, isEmpty);
  });

  test('delta atualiza, remove registro revogado e avança cursor', () {
    final base = BaseLocalEmMemoria();
    final sincronizador = SincronizadorLocal(base);

    sincronizador.aplicar(
      const LoteDeltaLocal(
        cursor: 10,
        alteracoes: [
          AlteracaoLocal(
            entidade: 'configuracao_core',
            registroId: 'cfg1',
            versao: 2,
            dados: {'valor': 20},
            excluido: false,
          ),
        ],
      ),
    );
    expect(base.obter('configuracao_core', 'cfg1')?.dados['valor'], 20);

    sincronizador.aplicar(
      const LoteDeltaLocal(
        cursor: 11,
        alteracoes: [
          AlteracaoLocal(
            entidade: 'configuracao_core',
            registroId: 'cfg1',
            versao: 2,
            dados: {},
            excluido: true,
          ),
        ],
      ),
    );
    expect(base.obter('configuracao_core', 'cfg1'), isNull);
    expect(base.cursor, 11);
  });
}
