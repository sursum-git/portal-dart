import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:clientes/clientes.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';
import 'package:sincronizacao_offline/sincronizacao_offline.dart';

import '../lib/clientes/pagina_edicao_cliente.dart';

const unidade = '00000000-0000-4000-8000-000000000001';
const clienteId = '00000000-0000-4000-8000-000000000002';
const tipoId = '00000000-0000-4000-8000-000000000003';

Map<String, Object?> dados([String nome = 'Alfa', String id = clienteId]) => {
  'id': id, 'nomeAbreviado': nome, 'razaoSocial': 'Alfa Ltda',
  'codigoErpPadrao': 'AB', 'situacaoPadraoId': tipoId, 'versao': 3,
  'situacaoIntegracao': 'pendente',
  'unidades': [{'unidadeId': unidade, 'codigoErpExcecao': 'U1', 'situacaoExcecaoId': null}],
  'documentos': [{'id': 'doc', 'tipoDocumentoId': tipoId, 'valor': 'ISENTO'}],
  'enderecos': [{'id': 'end', 'logradouro': 'Rua do Sol', 'tipos': [{'tipoId': tipoId, 'padrao': true}]}],
  'contatos': [{'id': 'con', 'valor': 'alfa@example.test',
    'finalidades': [{'tipoContatoId': tipoId, 'principal': true}], 'aplicativosComunicacaoIds': [tipoId]}],
};

final class Remoto implements FonteRemotaClientes {
  Future<List<ModeloCliente>> Function() leitura = () async => [];
  Future<ModeloCliente> Function(OperacaoLocal) escrita = (op) async =>
    ModeloCliente.fromJson({...op.dados, 'versao': op.versaoBase + 1});
  @override
  Future<List<ModeloCliente>> listar() => leitura();
  @override
  Future<ModeloCliente> enviar(OperacaoLocal operacao) => escrita(operacao);
}

RepositorioClientes abrir(BaseLocal base, FilaOperacoesOffline fila, FonteRemotaClientes remoto) =>
  RepositorioClientes(baseLocal: base, fila: fila, remoto: remoto);

ClienteApiClientes api(Future<http.Response> Function(http.Request) atender) => ClienteApiClientes(
  clienteHttp: MockClient(atender), enderecoBase: Uri.parse('https://api.example.test'),
  tokenAcesso: () => 'sessao-de-teste', unidadeId: unidade,
);

void main() {
  test('JSON e cópia preservam agregado completo e situação informada pelo ERP', () {
    final original = dados();
    final json = ModeloCliente.fromJson(original).copiar(nomeAbreviado: 'Outra').paraJson();
    for (final chave in ['unidades', 'documentos', 'enderecos', 'contatos', 'situacaoIntegracao']) {
      expect(json[chave], original[chave], reason: chave);
    }
  });

  for (final status in [401, 403]) {
    test('HTTP $status bloqueia leitura local, tela e reenvio', () async {
      final remoto = Remoto();
      final repo = abrir(BaseLocalEmMemoria(), FilaOperacoesOffline(), remoto);
      final controle = ControladorClientes(repo);
      await controle.salvar(ModeloCliente.fromJson(dados()));
      remoto.leitura = () async => throw FalhaClienteRemoto(status, 'Sessão indisponível');
      await controle.carregar();
      expect(controle.clientes, isEmpty);
      expect(repo.listar(), isEmpty);
      expect(repo.obter(clienteId), isNull);
      var chamadas = 0;
      remoto.escrita = (op) async { chamadas++; return ModeloCliente.fromJson(dados()); };
      await controle.sincronizar();
      expect(chamadas, 0);
    });
  }

  test('reabertura offline do vínculo que recebeu 403 conserva o bloqueio de dados e fila', () async {
    final pasta = await Directory.systemTemp.createTemp('portal-revogacao');
    addTearDown(() => pasta.deleteSync(recursive: true));
    final arquivo = '${pasta.path}/base.db';
    const escopo = 'api|usuario|contratante|unidade|login-anterior';
    final primeira = BaseLocalSqlite.abrir(arquivo, escopo: escopo);
    final negado = Remoto()..leitura = () async => throw const FalhaClienteRemoto(403, 'Acesso retirado');
    final original = abrir(primeira, FilaOperacoesOffline(armazenamento: primeira), negado);
    await original.salvar(ModeloCliente.fromJson(dados()));
    await ControladorClientes(original).carregar();
    primeira.fechar();

    final semRede = Remoto()..leitura = () async => throw http.ClientException('Sem rede');
    var envios = 0;
    semRede.escrita = (op) async { envios++; return ModeloCliente.fromJson(dados()); };
    final segunda = BaseLocalSqlite.abrir(arquivo, escopo: escopo);
    addTearDown(segunda.fechar);
    final reaberto = abrir(segunda, FilaOperacoesOffline(armazenamento: segunda), semRede);
    final tela = ControladorClientes(reaberto);
    await tela.carregar();
    expect(tela.clientes, isEmpty);
    expect(reaberto.listar(), isEmpty);
    expect(reaberto.obter(clienteId), isNull);
    await tela.sincronizar();
    expect(envios, 0);
    final nova = BaseLocalSqlite.abrir(arquivo, escopo: 'api|usuario|contratante|unidade|login-novo');
    addTearDown(nova.fechar);
    final novo = abrir(nova, FilaOperacoesOffline(armazenamento: nova), Remoto());
    expect(novo.listar(), isEmpty);
    expect(nova.listarOperacoes(), isEmpty);
    await novo.salvar(ModeloCliente.fromJson(dados('Novo vínculo')));
    expect(novo.obter(clienteId)!.nomeAbreviado, 'Novo vínculo');
  });

  for (final criacao in [true, false]) {
    test('duas edições antes de enviar produzem uma única escrita com a última intenção ($criacao)', () async {
      final remoto = Remoto();
      final fila = FilaOperacoesOffline();
      final repo = abrir(BaseLocalEmMemoria(), fila, remoto);
      final primeiro = await repo.salvar(ModeloCliente.fromJson({...dados(), 'id': criacao ? '' : clienteId, 'versao': criacao ? 0 : 3}));
      await repo.salvar(primeiro.copiar(nomeAbreviado: 'Última edição'));
      final op = fila.pendentes.single;
      expect(op.tipo, criacao ? TipoOperacaoLocal.criar : TipoOperacaoLocal.alterar);
      expect(op.versaoBase, criacao ? 0 : 3);
      expect(op.dados['nomeAbreviado'], 'Última edição');
      await repo.sincronizar();
      expect(fila.pendentes, isEmpty);
      expect(repo.obter(primeiro.id)!.nomeAbreviado, 'Última edição');
    });
  }

  test('ACK anterior preserva a edição feita durante o envio e encadeia a versão', () async {
    final iniciado = Completer<void>();
    final resposta = Completer<ModeloCliente>();
    final remoto = Remoto()..escrita = (op) { iniciado.complete(); return resposta.future; };
    final fila = FilaOperacoesOffline();
    final repo = abrir(BaseLocalEmMemoria(), fila, remoto);
    final primeiro = await repo.salvar(ModeloCliente.fromJson(dados()));
    final envio = repo.sincronizar();
    await iniciado.future;
    await repo.salvar(primeiro.copiar(nomeAbreviado: 'Segundo'));
    resposta.complete(primeiro.copiar(versao: 4));
    await envio;
    expect(repo.obter(clienteId)!.nomeAbreviado, 'Segundo');
    expect(fila.pendentes.single.versaoBase, 4);
  });

  test('ACK perdido e reabertura reproduzem POST idêntico e apenas uma auditoria', () async {
    final pasta = await Directory.systemTemp.createTemp('portal-replay');
    addTearDown(() => pasta.deleteSync(recursive: true));
    final caminho = '${pasta.path}/base.db';
    final recibos = <String, String>{};
    final corpos = <String>[];
    var auditorias = 0;
    final transporte = api((pedido) async {
      expect(pedido.method, 'POST');
      expect(pedido.url.path, '/api/clientes');
      final chave = pedido.headers['Idempotency-Key']!;
      corpos.add(pedido.body);
      final entrada = jsonDecode(pedido.body) as Map;
      final resultado = recibos.putIfAbsent(chave, () {
        auditorias++;
        return jsonEncode({...dados(), 'id': entrada['id'], 'versao': 1});
      });
      if (corpos.length == 1) throw http.ClientException('ACK perdido');
      return http.Response(resultado, 201);
    });
    final primeira = BaseLocalSqlite.abrir(caminho);
    final repo = abrir(primeira, FilaOperacoesOffline(armazenamento: primeira), transporte);
    final cliente = await repo.salvar(ModeloCliente.fromJson({...dados(), 'id': '', 'versao': 0}));
    await expectLater(repo.sincronizar(), throwsA(isA<http.ClientException>()));
    primeira.fechar();
    final segunda = BaseLocalSqlite.abrir(caminho);
    addTearDown(segunda.fechar);
    final fila = FilaOperacoesOffline(armazenamento: segunda);
    final reaberto = abrir(segunda, fila, transporte);
    await reaberto.sincronizar();
    expect(auditorias, 1);
    expect(recibos.length, 1);
    expect(corpos, [corpos.first, corpos.first]);
    expect(fila.pendentes, isEmpty);
    expect(reaberto.obter(cliente.id)!.versao, 1);
  });

  test('422 rejeita um registro e permite que o seguinte termine', () async {
    final remoto = Remoto()..escrita = (op) async {
      if (op.registroId == clienteId) throw const FalhaClienteRemoto(422, 'Valor inválido');
      return ModeloCliente.fromJson({...op.dados, 'versao': 4});
    };
    final repo = abrir(BaseLocalEmMemoria(), FilaOperacoesOffline(), remoto);
    final controle = ControladorClientes(repo);
    await controle.salvar(ModeloCliente.fromJson(dados()));
    await controle.salvar(ModeloCliente.fromJson(dados('Beta', 'b')));
    await controle.sincronizar();
    expect(controle.clientes.last.versao, 4);
    expect(repo.obter(clienteId)!.paraJson()['estadoLocal'], 'rejeitado');
  });

  test('reabrir o mesmo SQLite isola registros, cursor e fila por identidade completa', () async {
    final pasta = await Directory.systemTemp.createTemp('portal-escopos');
    addTearDown(() => pasta.deleteSync(recursive: true));
    final caminho = '${pasta.path}/base.db';
    BaseLocalSqlite abrirEscopo(String usuario, String contratante, String unidadeId) =>
      Function.apply(BaseLocalSqlite.abrir, [caminho], {
        #escopo: jsonEncode(['https://api.example.test', usuario, contratante, unidadeId]),
      }) as BaseLocalSqlite;
    final a = abrirEscopo('u1', 't1', 'a');
    final repo = abrir(a, FilaOperacoesOffline(armazenamento: a), Remoto());
    await repo.salvar(ModeloCliente.fromJson(dados()));
    a.atualizarCursor(12);
    a.fechar();
    for (final chaves in [['u2','t1','a'],['u1','t2','a'],['u1','t1','b']]) {
      final b = abrirEscopo(chaves[0], chaves[1], chaves[2]);
      expect(b.listar('cliente'), isEmpty);
      expect(b.listarOperacoes(), isEmpty);
      expect(b.cursor, 0);
      b.fechar();
    }
    final novamente = abrirEscopo('u1', 't1', 'a');
    addTearDown(novamente.fechar);
    expect(novamente.listar('cliente').single.id, clienteId);
    expect(novamente.listarOperacoes().single.registroId, clienteId);
    expect(novamente.cursor, 12);
  });

  test('falha no UUID da operação não deixa cliente órfão', () async {
    final base = BaseLocalEmMemoria();
    final fila = FilaOperacoesOffline();
    final repo = RepositorioClientes(baseLocal: base, fila: fila, remoto: Remoto(),
      geradorIdentificador: GeradorQueFalha());
    await expectLater(repo.salvar(ModeloCliente.fromJson(dados())), throwsStateError);
    expect(repo.obter(clienteId), isNull);
    expect(fila.pendentes, isEmpty);
  });

  test('lote atrasado com tombstone mantém registro e cursor intactos', () {
    final base = BaseLocalEmMemoria();
    base.salvar(RegistroLocal(entidade: 'cliente', id: clienteId, versao: 3, dados: dados()));
    base.atualizarCursor(10);
    expect(() => SincronizadorLocal(base).aplicar(const LoteDeltaLocal(cursor: 8, alteracoes: [
      AlteracaoLocal(entidade: 'cliente', registroId: clienteId, versao: 2, dados: {}, excluido: true),
    ])), throwsStateError);
    expect(base.cursor, 10);
    expect(base.obter('cliente', clienteId), isNotNull);
  });

  test('API segue deslocamento e limite devolvidos até o fim da lista', () async {
    final chamadas = <int>[];
    final transporte = api((pedido) async {
      final offset = int.parse(pedido.url.queryParameters['deslocamento'] ?? '0');
      chamadas.add(offset);
      final itens = offset < 2 ? [dados('Nome $offset', 'id-$offset')] : [];
      return http.Response(jsonEncode({'itens': itens, 'limite': 1, 'deslocamento': offset}), 200);
    });
    expect((await transporte.listar()).map((x) => x.id), ['id-0', 'id-1']);
    expect(chamadas, [0, 1, 2]);
  });

  testWidgets('abas mostram filhos reais e permitem iniciar manutenção', (tester) async {
    final cliente = ModeloCliente.fromJson(dados());
    final repo = abrir(BaseLocalEmMemoria(), FilaOperacoesOffline(), Remoto()..leitura = (() async => [cliente]));
    final controle = ControladorClientes(repo);
    await controle.carregar();
    await tester.pumpWidget(MaterialApp(home: PaginaEdicaoCliente(controlador: controle, cliente: cliente)));
    for (final item in {'Documentos': 'ISENTO', 'Endereços': 'Rua do Sol', 'Contatos': 'alfa@example.test'}.entries) {
      await tester.tap(find.text(item.key).first);
      await tester.pumpAndSettle();
      expect(find.text(item.value), findsOneWidget);
      expect(find.byTooltip('Corrigir'), findsOneWidget);
      expect(find.byTooltip('Substituir'), findsOneWidget);
    }
  });
}

final class GeradorQueFalha implements GeradorIdentificadorOffline {
  @override
  String gerar() => throw StateError('Falha de armazenamento simulada');
}
