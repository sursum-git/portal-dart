import 'package:material_ui/material_ui.dart';

import 'modelo_cliente.dart';
import 'repositorio_clientes.dart';

final class ControladorClientes extends ChangeNotifier {
  ControladorClientes(this._repositorio);

  final RepositorioClientes _repositorio;
  List<ModeloCliente> _clientes = const [];
  String _filtro = '';
  bool _carregando = false;
  String? _mensagemErro;

  List<ModeloCliente> get clientes => List.unmodifiable(_clientes);
  bool get carregando => _carregando;
  String? get mensagemErro => _mensagemErro;

  List<ModeloCliente> get filtrados {
    final termo = _filtro.trim().toLowerCase();
    if (termo.isEmpty) {
      return clientes;
    }

    return _clientes
        .where(
          (cliente) =>
              cliente.nomeAbreviado.toLowerCase().contains(termo) ||
              cliente.razaoSocial.toLowerCase().contains(termo) ||
              (cliente.codigoErpPadrao?.toLowerCase().contains(termo) ?? false),
        )
        .toList(growable: false);
  }

  Future<void> carregar() async {
    _carregando = true;
    _mensagemErro = null;
    notifyListeners();
    try {
      _clientes = await _repositorio.carregarRemoto();
    } on Object catch (erro) {
      _clientes = _repositorio.listar();
      _mensagemErro = erro.toString();
    } finally {
      _carregando = false;
      notifyListeners();
    }
  }

  void aplicarFiltro(String filtro) {
    _filtro = filtro;
    notifyListeners();
  }

  Future<ModeloCliente> salvar(ModeloCliente cliente) async {
    final salvo = await _repositorio.salvar(cliente);
    _clientes = _repositorio.listar();
    notifyListeners();
    return salvo;
  }

  Future<void> sincronizar() async {
    _carregando = true;
    _mensagemErro = null;
    notifyListeners();
    try {
      await _repositorio.sincronizar();
      _clientes = _repositorio.listar();
    } on Object catch (erro) {
      _mensagemErro = erro.toString();
    } finally {
      _carregando = false;
      notifyListeners();
    }
  }
}
