import 'dart:async';
import 'dart:convert';

import 'package:http/http.dart' as http;
import 'package:sincronizacao_offline/sincronizacao_offline.dart';

import 'modelo_cliente.dart';

abstract interface class FonteRemotaClientes {
  Future<List<ModeloCliente>> listar();
  Future<ModeloCliente> enviar(OperacaoLocal operacao);
}

final class ConflitoClienteRemoto implements Exception {
  const ConflitoClienteRemoto(this.mensagem);
  final String mensagem;
  @override
  String toString() => mensagem;
}

final class FalhaClienteRemoto implements Exception {
  const FalhaClienteRemoto(this.status, this.mensagem);
  final int status;
  final String mensagem;
  @override
  String toString() => mensagem;
}

final class ClienteApiClientes implements FonteRemotaClientes {
  ClienteApiClientes({
    required http.Client clienteHttp,
    required Uri enderecoBase,
    required FutureOr<String> Function() tokenAcesso,
    required String unidadeId,
  }) : _clienteHttp = clienteHttp,
       _enderecoBase = enderecoBase,
       _tokenAcesso = tokenAcesso,
       _unidadeId = unidadeId;

  final http.Client _clienteHttp;
  final Uri _enderecoBase;
  final FutureOr<String> Function() _tokenAcesso;
  final String _unidadeId;

  @override
  Future<List<ModeloCliente>> listar() async {
    final resposta = await _clienteHttp.get(
      _uri('/api/clientes', {'unidadeId': _unidadeId}),
      headers: await _cabecalhos(),
    );
    final json = _decodificar(resposta);
    final itens = json['itens'];
    if (itens is! List) {
      throw const FalhaClienteRemoto(500, 'Resposta de listagem de Clientes inválida.');
    }

    return itens
        .whereType<Map>()
        .map((item) => ModeloCliente.fromJson(Map<String, Object?>.from(item)))
        .toList(growable: false);
  }

  @override
  Future<ModeloCliente> enviar(OperacaoLocal operacao) async {
    if (operacao.tipo == TipoOperacaoLocal.excluir) {
      throw const FalhaClienteRemoto(405, 'Exclusão de Cliente não é permitida.');
    }
    final criacao = operacao.tipo == TipoOperacaoLocal.criar;
    final corpo = Map<String, Object?>.from(operacao.dados)
      ..['id'] = operacao.registroId
      ..['unidadeId'] = _unidadeId;
    if (!criacao) {
      corpo['versao'] = operacao.versaoBase;
    }
    corpo.remove('situacaoIntegracao');
    if (corpo['situacaoPadraoId'] == '') {
      corpo.remove('situacaoPadraoId');
    }

    final cabecalhos = await _cabecalhos()
      ..['Content-Type'] = 'application/json'
      ..['Idempotency-Key'] = operacao.id;
    final uri = _uri(criacao ? '/api/clientes' : '/api/clientes/${operacao.registroId}');
    final resposta = criacao
        ? await _clienteHttp.post(uri, headers: cabecalhos, body: jsonEncode(corpo))
        : await _clienteHttp.patch(uri, headers: cabecalhos, body: jsonEncode(corpo));
    if (resposta.statusCode == 409) {
      throw ConflitoClienteRemoto(_mensagem(resposta, 'Conflito ao salvar Cliente.'));
    }

    return ModeloCliente.fromJson(_decodificar(resposta));
  }

  Uri _uri(String caminho, [Map<String, String>? consulta]) =>
      _enderecoBase.resolve(caminho).replace(queryParameters: consulta);

  Future<Map<String, String>> _cabecalhos() async => {
    'Accept': 'application/json',
    'Authorization': 'Bearer ${await _tokenAcesso()}',
    'X-Unidade-Id': _unidadeId,
  };

  Map<String, Object?> _decodificar(http.Response resposta) {
    if (resposta.statusCode < 200 || resposta.statusCode >= 300) {
      throw FalhaClienteRemoto(
        resposta.statusCode,
        _mensagem(resposta, 'Falha na API de Clientes.'),
      );
    }
    final json = jsonDecode(utf8.decode(resposta.bodyBytes));
    if (json is! Map) {
      throw const FalhaClienteRemoto(500, 'Resposta da API de Clientes inválida.');
    }

    return Map<String, Object?>.from(json);
  }

  String _mensagem(http.Response resposta, String padrao) {
    try {
      final json = jsonDecode(utf8.decode(resposta.bodyBytes));
      if (json is Map && json['mensagem'] is String) {
        return json['mensagem'] as String;
      }
    } on Object {
      // Usa a mensagem padrão quando o erro não vier em JSON.
    }
    return padrao;
  }
}
