import 'dart:async';
import 'dart:convert';

import 'package:http/http.dart' as http;
import 'package:sincronizacao_offline/sincronizacao_offline.dart';

import 'modelo_cliente.dart';

abstract interface class FonteRemotaClientes {
  Future<List<ModeloCliente>> listar();
  Future<ModeloCliente> enviar(OperacaoLocal operacao);
}

abstract interface class FonteDeltaClientes {
  Future<LoteDeltaLocal> delta(int cursor);
  Future<ModeloCliente> consultar(String id);
}

final class ConflitoClienteRemoto implements Exception {
  const ConflitoClienteRemoto(this.mensagem, [this.codigo = 'conflito_versao']);
  final String codigo;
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

final class ClienteApiClientes implements FonteRemotaClientes, FonteDeltaClientes {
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
    final clientes = <String, ModeloCliente>{};
    var deslocamento = 0;
    while (true) {
      final resposta = await _clienteHttp.get(_uri('/api/clientes', {
        'unidadeId': _unidadeId, 'limite': '200', 'deslocamento': deslocamento.toString(),
      }), headers: await _cabecalhos());
      final pagina = _decodificar(resposta);
      final limite = pagina['limite'];
      final itens = pagina['itens'];
      if (pagina['deslocamento'] != deslocamento || limite is! int || limite < 1 || limite > 200 ||
          itens is! List || itens.length > limite) throw const FormatException('Paginação inválida.');
      for (final objeto in itens) {
        final cliente = ModeloCliente.fromJson(Map<String, Object?>.from(objeto as Map));
        if (cliente.id.isEmpty || clientes.containsKey(cliente.id)) {
          throw const FormatException('Página inconsistente. Recarregue a listagem.');
        }
        clientes[cliente.id] = cliente;
      }
      if (itens.length < limite) return clientes.values.toList(growable: false);
      deslocamento += itens.length;
    }
  }

  @override
  Future<LoteDeltaLocal> delta(int cursor) async {
    final resposta = await _clienteHttp.get(_uri('/api/clientes/delta',
      {'unidadeId': _unidadeId, 'cursor': cursor.toString()}), headers: await _cabecalhos());
    final json = _decodificar(resposta);
    if (json['cursorBase'] != cursor) throw const FormatException('Cursor de origem incompatível.');
    final itens = json['alteracoes'] as List;
    return LoteDeltaLocal(cursor: json['cursor'] as int, alteracoes: itens.map((item) {
      final m = item as Map;
      final id = m['registroId'] as String;
      final excluido = m['excluido'] as bool;
      final dados = excluido ? <String,Object?>{} : Map<String,Object?>.from(m['dados'] as Map);
      if (!excluido && (dados['id'] != id || dados['versao'] != m['versao'])) {
        throw const FormatException('Identidade/versão inválida no lote.');
      }
      if (!excluido) ModeloCliente.fromJson(dados);
      return AlteracaoLocal(entidade: 'cliente', registroId: id, versao: m['versao'] as int,
        dados: dados, excluido: excluido);
    }).toList());
  }

  @override
  Future<ModeloCliente> consultar(String id) async {
    final resposta = await _clienteHttp.get(_uri('/api/clientes/$id', {'unidadeId': _unidadeId}),
      headers: await _cabecalhos());
    return ModeloCliente.fromJson(_decodificar(resposta));
  }

  @override
  Future<ModeloCliente> enviar(OperacaoLocal operacao) async {
    if (operacao.tipo == TipoOperacaoLocal.excluir) {
      throw const FalhaClienteRemoto(405, 'Exclusão de Cliente não é permitida.');
    }
    final criacao = operacao.tipo == TipoOperacaoLocal.criar;
    final dados = operacao.dados;
    final grupo = dados['grupoFilho'] as String?;
    final acao = dados['acaoFilho'];
    final id = operacao.registroId;
    var caminho = criacao ? '/api/clientes' : '/api/clientes/$id';
    var metodo = criacao ? 'POST' : 'PATCH';
    final corpo = <String,Object?>{'unidadeId': _unidadeId};
    if (!criacao) corpo['versao'] = operacao.versaoBase;
    if (grupo == null) {
      if (criacao) corpo['id'] = id;
      final campos = dados['camposAlterados'] as List?;
      for (final campo in ['nomeAbreviado','razaoSocial','codigoErpPadrao']) {
        if (dados.containsKey(campo) && (criacao || campos == null || campos.contains(campo))) corpo[campo] = dados[campo];
      }
      if (!criacao && (campos == null || campos.contains('situacaoPadraoId')) &&
          (dados['situacaoPadraoId'] as String? ?? '').isNotEmpty) {
        corpo['situacaoPadraoId'] = dados['situacaoPadraoId'];
      }
    } else {
      if (!['documentos','enderecos','contatos'].contains(grupo)) throw ArgumentError.value(grupo);
      final filho = dados['filhoId'] as String?;
      caminho = '/api/clientes/$id/$grupo';
      if (filho != null) caminho += '/${Uri.encodeComponent(filho)}';
      if (acao == 'substituir') caminho += '/substituicoes';
      if (acao == 'preferir') caminho += grupo == 'enderecos' ? '/padrao' : '/principal';
      metodo = acao == 'corrigir' ? 'PATCH' : 'POST';
      corpo.addAll(Map<String,Object?>.from(dados['corpo'] as Map));
      corpo['versao'] = operacao.versaoBase;
      corpo['unidadeId'] = _unidadeId;
    }
    final cabecalhos = await _cabecalhos()
      ..['Content-Type'] = 'application/json'
      ..['Idempotency-Key'] = operacao.id;
    final uri = _uri(caminho);
    final resposta = metodo == 'POST'
        ? await _clienteHttp.post(uri, headers: cabecalhos, body: jsonEncode(corpo))
        : await _clienteHttp.patch(uri, headers: cabecalhos, body: jsonEncode(corpo));
    if (resposta.statusCode == 409) {
      final erro = jsonDecode(utf8.decode(resposta.bodyBytes));
      throw ConflitoClienteRemoto(_mensagem(resposta, 'Conflito ao salvar Cliente.'),
        erro is Map ? erro['codigo'] as String? ?? 'conflito_versao' : 'conflito_versao');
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
