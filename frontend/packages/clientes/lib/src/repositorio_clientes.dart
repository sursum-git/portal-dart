import 'package:sincronizacao_offline/sincronizacao_offline.dart';

import 'cliente_api_clientes.dart';
import 'modelo_cliente.dart';

final class RepositorioClientes {
  RepositorioClientes({
    required BaseLocal baseLocal,
    required FilaOperacoesOffline fila,
    required FonteRemotaClientes remoto,
    GeradorIdentificadorOffline? geradorIdentificador,
  }) : _baseLocal = baseLocal,
       _fila = fila,
       _remoto = remoto,
       _geradorIdentificador = geradorIdentificador ?? GeradorUuidV4();

  static const _entidade = 'cliente';

  final BaseLocal _baseLocal;
  final FilaOperacoesOffline _fila;
  final FonteRemotaClientes _remoto;
  final GeradorIdentificadorOffline _geradorIdentificador;

  List<ModeloCliente> listar() {
    final clientes = _baseLocal
        .listar(_entidade)
        .map((registro) => ModeloCliente.fromJson(registro.dados))
        .toList(growable: false);
    clientes.sort((a, b) {
      final nome = a.nomeAbreviado.toLowerCase().compareTo(b.nomeAbreviado.toLowerCase());
      return nome != 0 ? nome : a.id.compareTo(b.id);
    });
    return clientes;
  }

  ModeloCliente? obter(String id) {
    final registro = _baseLocal.obter(_entidade, id);
    return registro == null ? null : ModeloCliente.fromJson(registro.dados);
  }

  Future<List<ModeloCliente>> carregarRemoto() async {
    final clientes = await _remoto.listar();
    for (final cliente in clientes) {
      _persistir(cliente.copiar(situacaoIntegracao: SituacaoIntegracaoCliente.sincronizado));
    }
    return listar();
  }

  Future<ModeloCliente> salvar(ModeloCliente cliente) async {
    final criacao = cliente.id.isEmpty;
    final id = criacao ? _geradorIdentificador.gerar() : cliente.id;
    final pendente = cliente.copiar(
      id: id,
      situacaoIntegracao: SituacaoIntegracaoCliente.pendente,
    );
    _persistir(pendente);
    _fila.adicionar(
      OperacaoLocal.nova(
        entidade: _entidade,
        registroId: id,
        tipo: criacao ? TipoOperacaoLocal.criar : TipoOperacaoLocal.alterar,
        versaoBase: cliente.versao,
        dados: pendente.paraJson(),
        geradorIdentificador: _geradorIdentificador,
      ),
    );

    return pendente;
  }

  Future<void> sincronizar() async {
    for (final operacao in List<OperacaoLocal>.from(_fila.pendentes)) {
      if (operacao.entidade != _entidade) {
        continue;
      }
      try {
        final confirmado = await _remoto.enviar(operacao);
        _persistir(
          confirmado.copiar(situacaoIntegracao: SituacaoIntegracaoCliente.sincronizado),
        );
        _fila.confirmar(operacao.id);
      } on ConflitoClienteRemoto {
        final local = obter(operacao.registroId);
        if (local != null) {
          _persistir(local.copiar(situacaoIntegracao: SituacaoIntegracaoCliente.conflito));
        }
      }
    }
  }

  void aplicarDelta(LoteDeltaLocal lote) {
    SincronizadorLocal(_baseLocal).aplicar(lote);
  }

  void _persistir(ModeloCliente cliente) {
    _baseLocal.salvar(
      RegistroLocal(
        entidade: _entidade,
        id: cliente.id,
        versao: cliente.versao,
        dados: Map<String, Object?>.unmodifiable(cliente.paraJson()),
      ),
    );
  }
}
