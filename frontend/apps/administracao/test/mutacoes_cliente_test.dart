import 'dart:convert';

import 'package:clientes/clientes.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:sincronizacao_offline/sincronizacao_offline.dart';

import 'revisao_offline_clientes_test.dart' show api, clienteId, dados, tipoId, unidade;

void main() {
  test('filhos usam rotas do contrato, versão, chave e unidade a cada alteração', () async {
    final requisicoes = <http.Request>[];
    var versao = 3;
    final transporte = api((pedido) async {
      if (pedido.url.path == '/api/clientes/delta') {
        return http.Response(jsonEncode({'cursorBase': 0, 'cursor': 1, 'alteracoes': [
          {'registroId': clienteId, 'versao': 3, 'excluido': false, 'dados': dados()}]}), 200);
      }
      if (pedido.method == 'GET') {
        return http.Response(jsonEncode({'itens': [dados()], 'limite': 50, 'deslocamento': 0}), 200);
      }
      requisicoes.add(pedido);
      return http.Response(jsonEncode({...dados(), 'versao': ++versao}), 200);
    });
    final repo = RepositorioClientes(baseLocal: BaseLocalEmMemoria(), fila: FilaOperacoesOffline(), remoto: transporte);
    await repo.carregarRemoto();
    await repo.adicionar(clienteId, 'documentos', {'tipoDocumentoId': tipoId, 'valor': 'Inicial'});
    await repo.corrigir(clienteId, 'documentos', 'doc', {'valor': 'Correção'});
    await repo.substituir(clienteId, 'documentos', 'doc', {'tipoDocumentoId': tipoId, 'valor': 'Substituto'});
    await repo.preferir(clienteId, 'contatos', 'con', tipoId);
    await repo.preferir(clienteId, 'enderecos', 'end', tipoId);
    await repo.sincronizar();
    expect(requisicoes.map((x) => x.method), ['POST','PATCH','POST','POST','POST']);
    expect(requisicoes.map((x) => x.url.path.split('/').skip(3).join('/')), [
      'documentos','documentos/doc','documentos/doc/substituicoes','contatos/con/principal','enderecos/end/padrao']);
    expect(requisicoes.map((x) => jsonDecode(x.body)['versao']), [3,4,5,6,7]);
    expect(requisicoes.every((x) => jsonDecode(x.body)['unidadeId'] == unidade), isTrue);
    expect(requisicoes.map((x) => x.headers['Idempotency-Key']).toSet(), hasLength(5));
  });
}
