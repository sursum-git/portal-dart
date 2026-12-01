import 'package:clientes/clientes.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:sincronizacao_offline/sincronizacao_offline.dart';

import '../lib/clientes/pagina_clientes.dart';
import '../lib/clientes/pagina_edicao_cliente.dart';

final class _RemotoWidget implements FonteRemotaClientes {
  @override
  Future<List<ModeloCliente>> listar() async => const [
    ModeloCliente(
      id: 'cli-1',
      nomeAbreviado: 'Alfa',
      razaoSocial: 'Alfa Ltda',
      codigoErpPadrao: 'ERP-1',
      situacaoPadraoId: 'sit-1',
      versao: 1,
      situacaoIntegracao: SituacaoIntegracaoCliente.sincronizado,
    ),
  ];

  @override
  Future<ModeloCliente> enviar(OperacaoLocal operacao) async =>
      ModeloCliente.fromJson({...operacao.dados, 'versao': operacao.versaoBase + 1});
}

ControladorClientes _controlador() => ControladorClientes(
  RepositorioClientes(
    baseLocal: BaseLocalEmMemoria(),
    fila: FilaOperacoesOffline(),
    remoto: _RemotoWidget(),
  ),
);

void main() {
  testWidgets('lista pesquisa Clientes e mostra estado de sincronização', (tester) async {
    final controlador = _controlador();
    await tester.pumpWidget(
      MaterialApp(home: PaginaClientes(controlador: controlador)),
    );
    await tester.pumpAndSettle();

    expect(find.text('Alfa'), findsOneWidget);
    expect(find.text('Sincronizado'), findsOneWidget);
    await tester.enterText(find.byKey(const Key('busca-clientes')), 'inexistente');
    await tester.pump();
    expect(find.text('Nenhum cliente encontrado.'), findsOneWidget);
  });

  testWidgets('edição contém abas e valida os nomes obrigatórios', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: PaginaEdicaoCliente(controlador: _controlador()),
      ),
    );

    expect(find.text('Dados gerais'), findsOneWidget);
    expect(find.text('Documentos'), findsOneWidget);
    expect(find.text('Endereços'), findsOneWidget);
    expect(find.text('Contatos'), findsOneWidget);
    await tester.tap(find.text('Salvar'));
    await tester.pump();
    expect(find.text('Nome abreviado é obrigatório.'), findsOneWidget);
  });
}
