import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';

import 'cliente_api_clientes.dart';

final class SessaoClientes {
  const SessaoClientes({required this.origem, required this.usuarioId, required this.contratanteId,
    required this.unidadeId, required this.vinculo, required this.token, required this.expiraEm});
  final Uri origem;
  final String usuarioId, contratanteId, unidadeId, vinculo, token;
  final DateTime expiraEm;
  String get escopo => jsonEncode([origem.origin, usuarioId, contratanteId, unidadeId, vinculo]);
  bool valida(DateTime agora) => origem.hasAuthority &&
    (origem.scheme == 'https' || (origem.scheme == 'http' && ['localhost','127.0.0.1','[::1]'].contains(origem.host))) &&
    [usuarioId,contratanteId,unidadeId,vinculo,token].every((x) => x.trim().isNotEmpty) &&
    expiraEm.isAfter(agora);
}

abstract interface class ProvedorSessaoClientes {
  Future<SessaoClientes?> consultar();
  Future<SessaoClientes?> renovar();
  Stream<void> get mudancas;
}

final class GestorSessaoClientes extends ChangeNotifier {
  GestorSessaoClientes(this.fonte, {DateTime Function()? agora}) : _agora = agora ?? DateTime.now;
  final ProvedorSessaoClientes fonte;
  final DateTime Function() _agora;
  SessaoClientes? _atual;
  final _revogados = <String>{};
  Timer? _expiracao;
  int _geracao = 0;
  bool _encerrado = false;
  SessaoClientes? get atual => _atual?.valida(_agora()) == true ? _atual : null;
  void bloquear(String escopo) {
    if (_atual?.escopo != escopo) return;
    _revogados.add(escopo);
    _geracao++;
    _definir(null);
  }

  Future<void> atualizar() async {
    final geracao = ++_geracao;
    try {
      var credencial = await fonte.consultar();
      if (credencial != null && !credencial.expiraEm.isAfter(_agora())) {
        final anterior = credencial.escopo;
        credencial = await fonte.renovar();
        if (credencial?.escopo != anterior) credencial = null;
      }
      if (geracao != _geracao || _encerrado) return;
      _definir(credencial != null && credencial.valida(_agora()) && !_revogados.contains(credencial.escopo)
        ? credencial : null);
    } catch (_) {
      if (geracao == _geracao && !_encerrado) _definir(null);
    }
  }

  Future<String> tokenPara(String escopo) async {
    if (atual == null) await atualizar();
    final sessao = atual;
    if (sessao == null || sessao.escopo != escopo) {
      throw const FalhaClienteRemoto(401, 'É necessário iniciar uma sessão.');
    }
    return sessao.token;
  }

  void _definir(SessaoClientes? sessao) {
    _expiracao?.cancel();
    _atual = sessao;
    if (sessao != null) {
      _expiracao = Timer(sessao.expiraEm.difference(_agora()), () {
        _definir(null);
        unawaited(atualizar());
      });
    }
    notifyListeners();
  }

  @override
  void dispose() {
    _encerrado = true;
    _expiracao?.cancel();
    super.dispose();
  }
}
