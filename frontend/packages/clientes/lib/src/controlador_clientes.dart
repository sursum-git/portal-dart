import 'package:material_ui/material_ui.dart';

import 'modelo_cliente.dart';
import 'repositorio_clientes.dart';

final class ControladorClientes extends ChangeNotifier {
  ControladorClientes(this._repositorio);

  final RepositorioClientes _repositorio;
  List<ModeloCliente> _clientes = const [];
  String _filtro = '';
  String documento = '', situacao = '', unidade = '', sincronizacao = '';
  bool _descartado = false;
  bool get bloqueado => _repositorio.bloqueado;
  String get unidadeAtual => _repositorio.unidadeId;
  @override
  void dispose() { _descartado = true; super.dispose(); }
  void _notificar() { if (!_descartado) notifyListeners(); }

  bool _carregando = false;
  String? _mensagemErro;

  List<ModeloCliente> get clientes => bloqueado ? const [] : List.unmodifiable(_clientes);
  bool get carregando => _carregando;
  String? get mensagemErro => _mensagemErro;

  List<ModeloCliente> get filtrados {
    final termo = _filtro.trim().toLowerCase();
    return clientes.where((c) {
      final docs = c.documentos.map((v) => (v['valor'] ?? '').toString().toLowerCase());
      final busca = [c.nomeAbreviado, c.razaoSocial, c.codigoEfetivo(unidadeAtual) ?? '', ...docs]
        .any((v) => v.toLowerCase().contains(termo));
      return busca && (documento.isEmpty || docs.any((v) => v.contains(documento.toLowerCase()))) &&
        (situacao.isEmpty || c.situacaoEfetiva(unidadeAtual) == situacao) &&
        (unidade.isEmpty || c.vinculo(unidade) != null) &&
        (sincronizacao.isEmpty || sincronizacao == c.estadoLocal.name);
    }).toList(growable: false);
  }

  void filtros({String? porDocumento, String? porSituacao, String? porUnidade, String? porSincronizacao}) {
    documento = porDocumento ?? documento; situacao = porSituacao ?? situacao;
    unidade = porUnidade ?? unidade; sincronizacao = porSincronizacao ?? sincronizacao; _notificar();
  }

  Future<void> carregar() async {
    _carregando = true;
    _mensagemErro = null;
    _notificar();
    try {
      _clientes = await _repositorio.carregarRemoto();
    } on Object catch (erro) {
      _clientes = _repositorio.listar();
      _mensagemErro = erro.toString();
    } finally {
      _carregando = false;
      _notificar();
    }
  }

  void aplicarFiltro(String filtro) {
    _filtro = filtro;
    _notificar();
  }

  Future<ModeloCliente> salvar(ModeloCliente cliente) async {
    final salvo = await _repositorio.salvar(cliente);
    _clientes = _repositorio.listar();
    _notificar();
    return salvo;
  }

  Future<void> sincronizar() async {
    _carregando = true;
    _mensagemErro = null;
    _notificar();
    try {
      if (_repositorio.usaDelta) await _repositorio.carregarRemoto();
      await _repositorio.sincronizar();
      if (_repositorio.usaDelta && _repositorio.ultimoEnvioConfirmado) await _repositorio.carregarRemoto();
    } on Object catch (erro) {
      _mensagemErro = erro.toString();
    } finally {
      _clientes = _repositorio.listar();
      _carregando = false;
      _notificar();
    }
  }

  Future<void> resolver(String id, bool manterLocal) async {
    await _repositorio.resolver(id, manterLocal: manterLocal); await sincronizar();
  }

  Future<void> alterarFilho(String id, String grupo, String acao, String? filho, Map<String,Object?> dados) async {
    switch (acao) {
      case 'adicionar': await _repositorio.adicionar(id, grupo, dados);
      case 'corrigir': await _repositorio.corrigir(id, grupo, filho!, dados);
      case 'substituir': await _repositorio.substituir(id, grupo, filho!, dados);
      case 'preferir': await _repositorio.preferir(id, grupo, filho!, dados['tipoId'] as String);
      default: throw ArgumentError.value(acao);
    }
    _clientes = _repositorio.listar();
    _notificar();
    await sincronizar();
  }
}
