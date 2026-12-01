library;

import 'dart:math';

enum TipoOperacaoLocal { criar, alterar, excluir }

abstract interface class GeradorIdentificadorOffline {
  String gerar();
}

final class GeradorUuidV4 implements GeradorIdentificadorOffline {
  GeradorUuidV4({Random? aleatorio})
    : _aleatorio = aleatorio ?? Random.secure();

  final Random _aleatorio;

  @override
  String gerar() {
    final bytes = List<int>.generate(16, (_) => _aleatorio.nextInt(256));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;

    final hexadecimal = bytes
        .map((valor) => valor.toRadixString(16).padLeft(2, '0'))
        .join();

    return '${hexadecimal.substring(0, 8)}-'
        '${hexadecimal.substring(8, 12)}-'
        '${hexadecimal.substring(12, 16)}-'
        '${hexadecimal.substring(16, 20)}-'
        '${hexadecimal.substring(20)}';
  }
}

final class OperacaoLocal {
  const OperacaoLocal({
    required this.id,
    required this.entidade,
    required this.registroId,
    required this.tipo,
    required this.versaoBase,
    required this.dados,
  });

  factory OperacaoLocal.nova({
    required String entidade,
    required String registroId,
    required TipoOperacaoLocal tipo,
    required int versaoBase,
    required Map<String, Object?> dados,
    GeradorIdentificadorOffline? geradorIdentificador,
  }) {
    return OperacaoLocal(
      id: (geradorIdentificador ?? GeradorUuidV4()).gerar(),
      entidade: entidade,
      registroId: registroId,
      tipo: tipo,
      versaoBase: versaoBase,
      dados: dados,
    );
  }

  final String id;
  final String entidade;
  final String registroId;
  final TipoOperacaoLocal tipo;
  final int versaoBase;
  final Map<String, Object?> dados;
}

final class FilaOperacoesOffline {
  final Map<String, OperacaoLocal> _operacoes = {};

  List<OperacaoLocal> get pendentes => List.unmodifiable(_operacoes.values);

  void adicionar(OperacaoLocal operacao) {
    final existente = _operacoes[operacao.id];
    if (existente != null &&
        (existente.entidade != operacao.entidade ||
            existente.registroId != operacao.registroId ||
            existente.tipo != operacao.tipo ||
            existente.versaoBase != operacao.versaoBase)) {
      throw StateError('UUID reutilizado para outra operação.');
    }
    _operacoes.putIfAbsent(operacao.id, () => operacao);
  }

  void confirmar(String operacaoId) => _operacoes.remove(operacaoId);
}

final class RegistroLocal {
  const RegistroLocal({
    required this.entidade,
    required this.id,
    required this.versao,
    required this.dados,
  });

  final String entidade;
  final String id;
  final int versao;
  final Map<String, Object?> dados;
}

final class AlteracaoLocal {
  const AlteracaoLocal({
    required this.entidade,
    required this.registroId,
    required this.versao,
    required this.dados,
    required this.excluido,
  });

  final String entidade;
  final String registroId;
  final int versao;
  final Map<String, Object?> dados;
  final bool excluido;
}

final class LoteDeltaLocal {
  const LoteDeltaLocal({required this.cursor, required this.alteracoes});

  final int cursor;
  final List<AlteracaoLocal> alteracoes;
}

abstract interface class BaseLocal {
  int get cursor;
  RegistroLocal? obter(String entidade, String id);
  void salvar(RegistroLocal registro);
  void excluir(String entidade, String id);
  void atualizarCursor(int cursor);
}

final class BaseLocalEmMemoria implements BaseLocal {
  final Map<String, RegistroLocal> _registros = {};
  int _cursor = 0;

  @override
  int get cursor => _cursor;

  @override
  RegistroLocal? obter(String entidade, String id) =>
      _registros['$entidade|$id'];

  @override
  void salvar(RegistroLocal registro) {
    final chave = '${registro.entidade}|${registro.id}';
    final existente = _registros[chave];
    if (existente == null || existente.versao <= registro.versao) {
      _registros[chave] = registro;
    }
  }

  @override
  void excluir(String entidade, String id) =>
      _registros.remove('$entidade|$id');

  @override
  void atualizarCursor(int cursor) {
    if (cursor < _cursor) {
      throw StateError('Cursor não pode retroceder.');
    }
    _cursor = cursor;
  }
}

final class SincronizadorLocal {
  const SincronizadorLocal(this._base);

  final BaseLocal _base;

  void aplicar(LoteDeltaLocal lote) {
    for (final alteracao in lote.alteracoes) {
      if (alteracao.excluido) {
        _base.excluir(alteracao.entidade, alteracao.registroId);
      } else {
        _base.salvar(
          RegistroLocal(
            entidade: alteracao.entidade,
            id: alteracao.registroId,
            versao: alteracao.versao,
            dados: Map.unmodifiable(alteracao.dados),
          ),
        );
      }
    }
    _base.atualizarCursor(lote.cursor);
  }
}
