import '../lib/sincronizacao_offline.dart';

Never _falhar(String mensagem) => throw StateError(mensagem);

void _igual(Object? esperado, Object? atual, String mensagem) {
  if (esperado != atual) {
    _falhar('$mensagem: esperado $esperado, recebido $atual');
  }
}

void main() {
  final fila = FilaOperacoesOffline();
  final operacao = OperacaoLocal.nova(
    entidade: 'configuracao_core',
    registroId: 'cfg1',
    tipo: TipoOperacaoLocal.alterar,
    versaoBase: 1,
    dados: {'valor': 20},
  );
  final formatoUuid = RegExp(
    r'^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$',
  );
  _igual(
    true,
    formatoUuid.hasMatch(operacao.id),
    'operação deve receber UUID v4',
  );
  fila.adicionar(operacao);
  fila.adicionar(operacao);
  _igual(1, fila.pendentes.length, 'reenvio não pode duplicar operação');
  fila.confirmar(operacao.id);
  _igual(0, fila.pendentes.length, 'confirmação deve retirar operação');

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
  _igual(
    20,
    base.obter('configuracao_core', 'cfg1')?.dados['valor'],
    'delta deve atualizar registro',
  );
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
  _igual(
    null,
    base.obter('configuracao_core', 'cfg1'),
    'revogação deve apagar registro local',
  );
  _igual(11, base.cursor, 'cursor deve avançar');

  print('2 testes Dart, 0 falhas');
}
