import 'package:clientes/clientes.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sincronizacao_offline/sincronizacao_offline.dart';

final class _RemotoControlador implements FonteRemotaClientes {
  @override
  Future<List<ModeloCliente>> listar() async => const [
    ModeloCliente(
      id: 'a',
      nomeAbreviado: 'Alfa',
      razaoSocial: 'Alfa Ltda',
      codigoErpPadrao: null,
      situacaoPadraoId: 'sit',
      versao: 1,
      situacaoIntegracao: SituacaoIntegracaoCliente.sincronizado,
    ),
    ModeloCliente(
      id: 'b',
      nomeAbreviado: 'Beta',
      razaoSocial: 'Beta Ltda',
      codigoErpPadrao: null,
      situacaoPadraoId: 'sit',
      versao: 1,
      situacaoIntegracao: SituacaoIntegracaoCliente.sincronizado,
    ),
  ];

  @override
  Future<ModeloCliente> enviar(OperacaoLocal operacao) async =>
      ModeloCliente.fromJson({...operacao.dados, 'versao': operacao.versaoBase + 1});
}

void main() {
  test('controlador carrega, filtra e notifica a interface', () async {
    final repositorio = RepositorioClientes(
      baseLocal: BaseLocalEmMemoria(),
      fila: FilaOperacoesOffline(),
      remoto: _RemotoControlador(),
    );
    final controlador = ControladorClientes(repositorio);
    var notificacoes = 0;
    controlador.addListener(() => notificacoes++);

    await controlador.carregar();
    expect(controlador.clientes, hasLength(2));

    controlador.aplicarFiltro('bet');
    expect(controlador.filtrados.single.nomeAbreviado, 'Beta');
    expect(notificacoes, greaterThanOrEqualTo(2));
  });
}
