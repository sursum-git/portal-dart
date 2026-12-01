import 'package:clientes/clientes.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sincronizacao_offline/sincronizacao_offline.dart';

final class _GeradorFixo implements GeradorIdentificadorOffline {
  _GeradorFixo(this.valor);
  final String valor;
  @override
  String gerar() => valor;
}

final class _RemotoFalso implements FonteRemotaClientes {
  _RemotoFalso({this.conflitar = false});

  bool conflitar;
  final List<OperacaoLocal> recebidas = [];
  final Map<String, ModeloCliente> porOperacao = {};

  @override
  Future<List<ModeloCliente>> listar() async => const [];

  @override
  Future<ModeloCliente> enviar(OperacaoLocal operacao) async {
    recebidas.add(operacao);
    if (conflitar) {
      throw const ConflitoClienteRemoto('versão vencida');
    }
    return porOperacao.putIfAbsent(
      operacao.id,
      () => ModeloCliente.fromJson({
        ...operacao.dados,
        'id': operacao.registroId,
        'versao': operacao.versaoBase + 1,
        'situacaoIntegracao': 'sincronizado',
      }),
    );
  }
}

void main() {
  test('modelo interpreta JSON da API sem carregar o contratante', () {
    final cliente = ModeloCliente.fromJson(const {
      'id': 'cli-1',
      'nomeAbreviado': 'Alfa',
      'razaoSocial': 'Alfa Ltda',
      'codigoErpPadrao': null,
      'situacaoPadraoId': 'sit-1',
      'versao': 4,
      'situacaoIntegracao': 'sincronizado',
    });

    expect(cliente.id, 'cli-1');
    expect(cliente.versao, 4);
    expect(cliente.paraJson(), isNot(contains('contratanteId')));
  });

  test('criação offline usa UUID, versão base e reenvio idempotente', () async {
    final base = BaseLocalEmMemoria();
    final fila = FilaOperacoesOffline();
    final remoto = _RemotoFalso();
    final repositorio = RepositorioClientes(
      baseLocal: base,
      fila: fila,
      remoto: remoto,
      geradorIdentificador: _GeradorFixo('11111111-1111-4111-8111-111111111111'),
    );

    final pendente = await repositorio.salvar(
      const ModeloCliente(
        id: '',
        nomeAbreviado: 'Novo',
        razaoSocial: 'Novo Ltda',
        codigoErpPadrao: null,
        situacaoPadraoId: 'sit-1',
        versao: 0,
        situacaoIntegracao: SituacaoIntegracaoCliente.sincronizado,
      ),
    );

    expect(pendente.id, '11111111-1111-4111-8111-111111111111');
    expect(pendente.situacaoIntegracao, SituacaoIntegracaoCliente.pendente);
    expect(fila.pendentes.single.versaoBase, 0);

    await repositorio.sincronizar();
    await repositorio.sincronizar();
    expect(remoto.recebidas, hasLength(1));
    expect(fila.pendentes, isEmpty);
    expect(
      repositorio.obter(pendente.id)?.situacaoIntegracao,
      SituacaoIntegracaoCliente.sincronizado,
    );
  });

  test('conflito mantém operação pendente e marca o registro', () async {
    final base = BaseLocalEmMemoria();
    final fila = FilaOperacoesOffline();
    final remoto = _RemotoFalso(conflitar: true);
    final repositorio = RepositorioClientes(
      baseLocal: base,
      fila: fila,
      remoto: remoto,
      geradorIdentificador: _GeradorFixo('22222222-2222-4222-8222-222222222222'),
    );
    final pendente = await repositorio.salvar(
      const ModeloCliente(
        id: 'cli-2',
        nomeAbreviado: 'Conflito',
        razaoSocial: 'Conflito Ltda',
        codigoErpPadrao: 'ERP-2',
        situacaoPadraoId: 'sit-1',
        versao: 7,
        situacaoIntegracao: SituacaoIntegracaoCliente.sincronizado,
      ),
    );

    await repositorio.sincronizar();

    expect(fila.pendentes, hasLength(1));
    expect(
      repositorio.obter(pendente.id)?.situacaoIntegracao,
      SituacaoIntegracaoCliente.conflito,
    );
  });

  test('delta remove Cliente revogado e avança cursor', () {
    final base = BaseLocalEmMemoria()
      ..salvar(
        const RegistroLocal(
          entidade: 'cliente',
          id: 'cli-3',
          versao: 1,
          dados: {
            'id': 'cli-3',
            'nomeAbreviado': 'Revogado',
            'razaoSocial': 'Revogado Ltda',
            'situacaoPadraoId': 'sit-1',
            'versao': 1,
            'situacaoIntegracao': 'sincronizado',
          },
        ),
      );
    final repositorio = RepositorioClientes(
      baseLocal: base,
      fila: FilaOperacoesOffline(),
      remoto: _RemotoFalso(),
    );

    repositorio.aplicarDelta(
      const LoteDeltaLocal(
        cursor: 20,
        alteracoes: [
          AlteracaoLocal(
            entidade: 'cliente',
            registroId: 'cli-3',
            versao: 2,
            dados: {},
            excluido: true,
          ),
        ],
      ),
    );

    expect(repositorio.obter('cli-3'), isNull);
    expect(base.cursor, 20);
  });
}
