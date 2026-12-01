import 'dart:async';
import 'dart:js_interop';
import 'dart:js_interop_unsafe';

import 'sincronizacao_offline.dart';

@JS('indexedDB')
external JSObject? get _indexedDB;

final class BaseLocalIndexada extends EstadoBaseLocal {
  BaseLocalIndexada._(this._banco, this._escopo);
  final JSObject _banco;
  final String _escopo;
  static const _nome = 'escopos';
  bool _fechada = false;
  Future<void> _pendente = Future.value();

  static Future<BaseLocalIndexada> abrir(String escopo) async {
    if (escopo.isEmpty) throw ArgumentError('Informe o escopo da sessão.');
    final fabrica = _indexedDB;
    if (fabrica == null) throw UnsupportedError('IndexedDB indisponível.');
    final pedido = fabrica.callMethod<JSObject>('open'.toJS, 'portal-clientes-v1'.toJS, 1.toJS);
    final aberto = Completer<JSObject>();
    pedido.setProperty('onupgradeneeded'.toJS, ((JSObject evento) {
      final db = pedido.getProperty<JSObject>('result'.toJS);
      db.callMethod<JSAny?>('createObjectStore'.toJS, _nome.toJS);
    }).toJS);
    pedido.setProperty('onsuccess'.toJS, ((JSObject evento) {
      final db = pedido.getProperty<JSObject>('result'.toJS);
      if (aberto.isCompleted) { db.callMethod<JSAny?>('close'.toJS); } else { aberto.complete(db); }
    }).toJS);
    void falhar(JSObject _) {
      if (!aberto.isCompleted) aberto.completeError(StateError('Não foi possível abrir o IndexedDB.'));
    }
    pedido.setProperty('onerror'.toJS, falhar.toJS);
    pedido.setProperty('onblocked'.toJS, falhar.toJS);
    final base = BaseLocalIndexada._(await aberto.future, escopo);
    try { await base.transacionar(() {}); return base; }
    catch (_) { await base.fechar(); rethrow; }
  }

  @override
  Future<T> transacionar<T>(T Function() acao) {
    if (_fechada) return Future.error(StateError('Base fechada.'));
    final resultado = _pendente.then((_) => _executar(acao));
    _pendente = resultado.then<void>((_) {}, onError: (Object _, StackTrace _) {});
    return resultado;
  }

  Future<T> _executar<T>(T Function() acao) {
    final finalizacao = Completer<T>();
    final tx = _banco.callMethod<JSObject>('transaction'.toJS, _nome.toJS, 'readwrite'.toJS);
    final tabela = tx.callMethod<JSObject>('objectStore'.toJS, _nome.toJS);
    final pedido = tabela.callMethod<JSObject>('get'.toJS, _escopo.toJS);
    final anterior = serializar();
    String? novo;
    late T retorno;
    Object? falha;
    StackTrace? pilha;
    pedido.setProperty('onsuccess'.toJS, ((JSObject evento) {
      try {
        final existente = pedido.getProperty<JSString?>('result'.toJS);
        if (existente != null) restaurar(existente.toDart);
        retorno = acao();
        novo = serializar();
        restaurar(anterior);
        if (novo != existente?.toDart) {
          tabela.callMethod<JSObject>('put'.toJS, novo!.toJS, _escopo.toJS);
        }
      } catch (erro, rastreio) {
        falha = erro; pilha = rastreio;
        tx.callMethod<JSAny?>('abort'.toJS);
      }
    }).toJS);
    tx.setProperty('oncomplete'.toJS, ((JSObject evento) {
      restaurar(novo!); finalizacao.complete(retorno);
    }).toJS);
    tx.setProperty('onabort'.toJS, ((JSObject evento) {
      restaurar(anterior);
      finalizacao.completeError(falha ?? StateError('O navegador recusou a gravação local.'), pilha);
    }).toJS);
    return finalizacao.future;
  }

  Future<void> fechar() async {
    _fechada = true; await _pendente; _banco.callMethod<JSAny?>('close'.toJS);
  }
}
