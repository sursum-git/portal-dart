import 'dart:convert';
import 'dart:io';

import 'package:administracao/clientes/pagina_edicao_cliente.dart';
import 'package:clientes/clientes.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:sincronizacao_offline/sincronizacao_offline.dart';

import 'revisao_offline_clientes_test.dart' show abrir, api, dados, Remoto, tipoId, unidade;

class CadastroDeTeste {
  CadastroDeTeste(this.remoto) {
    pasta = Directory.systemTemp.createTempSync('portal-cadastro-r2-');
    reabrir();
  }

  final FonteRemotaClientes remoto;
  late final Directory pasta;
  BaseLocalSqlite? _base;
  late FilaOperacoesOffline fila;
  late RepositorioClientes repo;

  void reabrir() {
    _base?.fechar();
    final base = BaseLocalSqlite.abrir('${pasta.path}/clientes.db', escopo: 'sessao-r2');
    _base = base;
    fila = FilaOperacoesOffline(armazenamento: base);
    repo = abrir(base, fila, remoto);
  }

  void encerrar() {
    _base?.fechar();
    pasta.deleteSync(recursive: true);
  }
}

http.Response resposta(int status, Map<String,Object?> corpo) =>
  http.Response.bytes(utf8.encode(jsonEncode(corpo)), status,
    headers: {'content-type': 'application/json; charset=utf-8'});

ModeloCliente novo(String nome) => ModeloCliente.fromJson({
  'id': '', 'nomeAbreviado': nome, 'razaoSocial': 'Cadastro Ltda',
  'versao': 0, 'situacaoIntegracao': 'pendente',
});

void main() {
  test('corrigir POST rejeitado após reabrir recria a chave, preserva o filho e recebe 201', () async {
    final pedidos = <http.Request>[];
    final remoto = api((pedido) async {
      pedidos.add(pedido);
      if (pedido.method != 'POST') return resposta(404, {'mensagem':'Cadastro ainda não existe.'});
      final carga = jsonDecode(pedido.body) as Map<String,dynamic>;
      if (pedido.url.path == '/api/clientes') {
        if (carga['nomeAbreviado'] == 'Recusado') return resposta(422, {'mensagem':'Nome indisponível.'});
        return resposta(201, {...dados(carga['nomeAbreviado'] as String, carga['id'] as String),
          'versao':1, 'documentos':[]});
      }
      final id = pedido.url.pathSegments[2];
      return resposta(201, {...dados('Corrigido', id), 'versao':2, 'documentos':[carga]});
    });
    final banco = CadastroDeTeste(remoto);
    addTearDown(banco.encerrar);
    final local = await banco.repo.salvar(novo('Recusado'));
    await banco.repo.adicionar(local.id, 'documentos', {'tipoDocumentoId':tipoId, 'valor':'DOC-LOCAL'});
    final chaveAntiga = banco.fila.pendentes.first.id;
    final chaveFilho = banco.fila.pendentes.last.id;
    await banco.repo.sincronizar();
    expect(banco.repo.obter(local.id)!.estadoLocal, EstadoLocalCliente.rejeitado);
    banco.reabrir();

    await banco.repo.salvar(banco.repo.obter(local.id)!.copiar(nomeAbreviado: 'Corrigido'));
    banco.reabrir();
    final operacoes = banco.fila.pendentes;
    expect(operacoes, hasLength(2));
    expect(operacoes.first.tipo, TipoOperacaoLocal.criar);
    expect(operacoes.first.estado, EstadoOperacao.pronta);
    expect(operacoes.first.id, isNot(chaveAntiga));
    expect(operacoes.last.id, chaveFilho);
    expect(operacoes.last.dependeDe, operacoes.first.id);
    expect(banco.repo.obter(local.id)!.documentos.single['valor'], 'DOC-LOCAL');
    await banco.repo.sincronizar();
    banco.reabrir();
    expect(pedidos.map((r) => r.url.path), ['/api/clientes', '/api/clientes', '/api/clientes/${local.id}/documentos']);
    expect(pedidos.map((r) => r.headers['Idempotency-Key']), [chaveAntiga, operacoes.first.id, chaveFilho]);
    expect(jsonDecode(pedidos[1].body)['id'], local.id);
    expect(jsonDecode(pedidos[1].body)['nomeAbreviado'], 'Corrigido');
    expect(jsonDecode(pedidos.last.body)['versao'], 1);
    expect(banco.fila.pendentes, isEmpty);
    expect(banco.repo.obter(local.id)!.versao, 2);
    expect(banco.repo.obter(local.id)!.estadoLocal, EstadoLocalCliente.confirmado);
  });

  test('descartar o POST 422 reaberto remove apenas seu cadastro e dependências sem rede', () async {
    final pedidos = <http.Request>[];
    final banco = CadastroDeTeste(api((pedido) async {
      pedidos.add(pedido);
      return resposta(pedido.method == 'GET' ? 404 : 422, {'mensagem':'Rejeitado'});
    }));
    addTearDown(banco.encerrar);
    final local = await banco.repo.salvar(novo('Recusado'));
    await banco.repo.adicionar(local.id, 'contatos', {'meio':'telefone','valor':'123'});
    await banco.repo.sincronizar();
    final outro = await banco.repo.salvar(novo('Independente'));
    banco.reabrir();
    await ControladorClientes(banco.repo).resolver(local.id, false);
    banco.reabrir();
    expect(pedidos.map((r) => r.method), ['POST']);
    expect(banco.repo.obter(local.id), isNull);
    expect(banco.repo.listar().single.id, outro.id);
    expect(banco.fila.pendentes.single.registroId, outro.id);
  });

  test('salvar edição do mestre por fotografia anterior mantém filho pendente após reabrir', () async {
    final remoto = Remoto()..leitura = () async => [ModeloCliente.fromJson(dados())];
    final banco = CadastroDeTeste(remoto);
    addTearDown(banco.encerrar);
    final foto = (await banco.repo.carregarRemoto()).single;
    await banco.repo.adicionar(foto.id, 'documentos', {'tipoDocumentoId':tipoId, 'valor':'SEGUNDO'});
    await banco.repo.salvar(foto.copiar(nomeAbreviado:'Nome depois do documento'));
    banco.reabrir();
    final recuperado = banco.repo.obter(foto.id)!;
    expect(recuperado.documentos.map((d) => d['valor']), ['ISENTO','SEGUNDO']);
    expect(recuperado.nomeAbreviado, 'Nome depois do documento');
    expect(banco.fila.pendentes, hasLength(2));
    expect(banco.fila.pendentes.last.dependeDe, banco.fila.pendentes.first.id);
  });

  testWidgets('formulário aberto preserva a versão, unidade, preferências e filho mais recentes no SQLite', (tester) async {
    final remoto = Remoto()..leitura = () async => [ModeloCliente.fromJson(dados())];
    final banco = CadastroDeTeste(remoto);
    addTearDown(banco.encerrar);
    final controle = ControladorClientes(banco.repo);
    await controle.carregar();
    final aberto = controle.clientes.single;
    await tester.pumpWidget(MaterialApp(home: PaginaEdicaoCliente(controlador: controle, cliente: aberto)));
    final contatoAtualizado = {...aberto.contatos.single, 'finalidades':[{'tipoContatoId':tipoId, 'principal':false}]};
    final unidades = [{'unidadeId':unidade, 'codigoErpExcecao':'NOVO', 'situacaoExcecaoId':tipoId}];
    remoto.leitura = () async => [ModeloCliente.fromJson({...dados(), 'versao':7, 'razaoSocial':'Razão nova',
      'unidades':unidades, 'contatos':[contatoAtualizado], 'situacaoIntegracao':'conflito'})];
    await controle.carregar();
    await banco.repo.adicionar(aberto.id, 'documentos', {'tipoDocumentoId':tipoId, 'valor':'SEGUNDO'});
    await tester.enterText(find.byKey(const Key('cliente-nome-abreviado')), 'Novo nome');
    await tester.tap(find.text('Salvar'));
    await tester.pumpAndSettle();
    await tester.pumpWidget(const SizedBox.shrink());

    banco.reabrir();
    final atual = banco.repo.obter(aberto.id)!;
    expect(atual.documentos.map((d) => d['valor']), ['ISENTO','SEGUNDO']);
    expect(atual.unidades, unidades);
    expect(atual.contatos, [contatoAtualizado]);
    expect(atual.enderecos, aberto.enderecos);
    expect(atual.situacaoErp, SituacaoIntegracaoCliente.conflito);
    expect(atual.razaoSocial, 'Razão nova');
    expect(atual.nomeAbreviado, 'Novo nome');
    expect(atual.versao, 7);
    expect(atual.estadoLocal, EstadoLocalCliente.pendente);
    final ops = banco.fila.pendentes;
    expect(ops, hasLength(2));
    expect(ops.first.dados['grupoFilho'], 'documentos');
    expect(ops.last.dependeDe, ops.first.id);
    expect(ops.last.versaoBase, 7);
    expect(ops.last.dados['camposAlterados'], ['nomeAbreviado']);
  });
}
