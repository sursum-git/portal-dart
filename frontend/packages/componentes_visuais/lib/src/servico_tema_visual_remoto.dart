import 'dart:convert';

import 'package:http/http.dart' as http;

import 'configuracao_tema_visual.dart';

class ServicoTemaVisualRemoto {
  ServicoTemaVisualRemoto(this._cliente);

  final http.Client _cliente;

  Future<ConfiguracaoTemaVisual?> consultar(Uri endereco) async {
    final resposta = await _cliente.get(endereco);

    if (resposta.statusCode == 404) {
      return null;
    }
    if (resposta.statusCode != 200) {
      throw StateError('Falha ao consultar tema visual: HTTP ${resposta.statusCode}.');
    }

    return ConfiguracaoTemaVisual.fromJson(
      Map<String, dynamic>.from(jsonDecode(resposta.body) as Map),
    );
  }
}
