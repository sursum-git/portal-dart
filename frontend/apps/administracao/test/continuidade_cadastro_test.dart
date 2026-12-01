import 'package:clientes/clientes.dart';
import 'dart:convert';

import 'package:material_ui/material_ui.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:sincronizacao_offline/sincronizacao_offline.dart';

import '../lib/main.dart';
import '../lib/clientes/pagina_edicao_cliente.dart';
import 'revisao_offline_clientes_test.dart' show abrir, api, clienteId, dados, Remoto, tipoId;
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

  test('409 pode ser resolvido com a versão atual e uma nova chave HTTP', () async {
    final pedidos = <http.Request>[];
    final transporte = api((pedido) async {
      if (pedido.method == 'GET') {
        return http.Response(jsonEncode({...dados('Servidor'), 'versao': 5}), 200);
      }
      pedidos.add(pedido);
      if (pedidos.length == 1) return http.Response(jsonEncode({'codigo':'conflito_versao', 'mensagem':'Mudou no servidor'}), 409);
      return http.Response.bytes(utf8.encode(jsonEncode({...dados('Edição local'), 'versao': 6})), 200,
        headers: {'content-type':'application/json; charset=utf-8'});
    });
    final fila = FilaOperacoesOffline();
    final repo = abrir(BaseLocalEmMemoria(), fila, transporte);
    await repo.salvar(ModeloCliente.fromJson(dados('Edição local')));
    await repo.sincronizar();
    expect(repo.obter(clienteId)!.estadoLocal, EstadoLocalCliente.conflito);
    await repo.resolver(clienteId, manterLocal: true);
    await repo.sincronizar();
    expect(jsonDecode(pedidos.last.body)['versao'], 5);
    expect(pedidos.first.headers['Idempotency-Key'], isNot(pedidos.last.headers['Idempotency-Key']));
    expect(repo.obter(clienteId)!.nomeAbreviado, 'Edição local');
    expect(fila.pendentes, isEmpty);
  });

  test('um item inválido conserva registros e cursor do lote anterior', () {
    final base = BaseLocalEmMemoria()..salvar(RegistroLocal(entidade:'cliente', id:clienteId, versao:3, dados:dados()))
      ..atualizarCursor(9);
    final repo = abrir(base, FilaOperacoesOffline(), Remoto());
    expect(() => repo.aplicarDelta(const LoteDeltaLocal(cursor: 10, alteracoes: [
      AlteracaoLocal(entidade:'cliente', registroId:clienteId, versao:3, dados:{}, excluido:true),
      AlteracaoLocal(entidade:'cliente', registroId:'outro', versao:2, dados:{'id':'trocado','versao':2}, excluido:false),
    ])), throwsFormatException);
    expect(base.cursor, 9);
    expect(repo.obter(clienteId), isNotNull);
  });

  testWidgets('erro no armazenamento mantém o formulário e libera outra tentativa', (tester) async {
    final base = BaseComFalha();
    final repo = abrir(base, FilaOperacoesOffline(armazenamento: base), Remoto());
    await tester.pumpWidget(MaterialApp(home: PaginaEdicaoCliente(controlador: ControladorClientes(repo))));
    await tester.enterText(find.byKey(const Key('cliente-nome-abreviado')), 'Alfa');
    await tester.enterText(find.byKey(const Key('cliente-razao-social')), 'Alfa Ltda');
    await tester.tap(find.text('Salvar'));
    await tester.pumpAndSettle();
    expect(find.textContaining('Disco cheio'), findsOneWidget);
    expect(tester.widget<TextButton>(find.widgetWithText(TextButton, 'Salvar')).onPressed, isNotNull);
    expect(find.text('Alfa Ltda'), findsOneWidget);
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
