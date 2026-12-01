import 'package:clientes/clientes.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:sincronizacao_offline/sincronizacao_offline.dart';

import '../lib/main.dart';
import 'revisao_offline_clientes_test.dart' show abrir, clienteId, dados, Remoto, tipoId;
import 'sessao_clientes_test.dart' show OrigemSessao;

final class BaseComFalha extends EstadoBaseLocal {
  @override
  void salvar(RegistroLocal registro) {
    super.salvar(registro);
    throw StateError('Disco cheio depois de inserir o registro');
  }
}

void main() {
  test('falha durante a transação reverte fila e registro no mesmo adaptador', () async {
    final base = BaseComFalha(), fila = FilaOperacoesOffline(armazenamento: base);
    final repo = abrir(base, fila, Remoto());
    await expectLater(repo.salvar(ModeloCliente.fromJson(dados())), throwsStateError);
    expect(base.listar('cliente'), isEmpty);
    expect(fila.pendentes, isEmpty);
  });

  test('filho incluído e corrigido offline mantém o mesmo UUID até confirmação', () async {
    final base = BaseLocalEmMemoria(), fila = FilaOperacoesOffline(armazenamento: base);
    final remoto = Remoto()..leitura = () async => [ModeloCliente.fromJson(dados())];
    final repo = abrir(base, fila, remoto);
    await repo.carregarRemoto();
    await repo.adicionar(clienteId, 'documentos', {'tipoDocumentoId': tipoId, 'valor': 'Novo'});
    final criado = repo.obter(clienteId)!.documentos.last;
    expect(criado['valor'], 'Novo');
    final id = criado['id'] as String;
    expect((fila.pendentes.single.dados['corpo'] as Map)['id'], id);
    await repo.corrigir(clienteId, 'documentos', id, {'valor': 'Corrigido'});
    expect(repo.obter(clienteId)!.documentos.last['valor'], 'Corrigido');
    expect(fila.pendentes.last.dados['filhoId'], id);
  });

  testWidgets('sem credencial de plataforma a aplicação pede login e oculta o cadastro', (tester) async {
    final fonte = OrigemSessao();
    await tester.pumpWidget(AplicacaoAdministracao(fonte: fonte,
      clienteHttp: MockClient((_) async => http.Response('{}', 404))));
    await tester.pumpAndSettle();
    expect(find.text('Inicie uma sessão para acessar Clientes.'), findsOneWidget);
    expect(find.text('Novo cliente'), findsNothing);
    await tester.pumpWidget(const SizedBox.shrink());
  });
}
