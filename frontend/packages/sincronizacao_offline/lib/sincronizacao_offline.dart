library;

export 'src/base_local_sqlite_stub.dart'
    if (dart.library.io) 'src/base_local_sqlite_nativo.dart';

import 'dart:convert';
import 'dart:math';

enum EstadoOperacao { pronta, enviada, rejeitada, conflito }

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
    this.estado = EstadoOperacao.pronta,
    this.dependeDe,
    this.motivo,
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
  final EstadoOperacao estado;
  final String? dependeDe;
  final String? motivo;

  OperacaoLocal atualizar({int? versao, EstadoOperacao? estado, String? motivo,
      bool liberar = false, Map<String, Object?>? novosDados}) => OperacaoLocal(
    id: id, entidade: entidade, registroId: registroId, tipo: tipo,
    versaoBase: versao ?? versaoBase, dados: novosDados ?? dados,
    estado: estado ?? this.estado, motivo: motivo, dependeDe: liberar ? null : dependeDe,
  );

  Map<String, Object?> serializar() => {
    'id': id, 'entidade': entidade, 'registro': registroId, 'tipo': tipo.name,
    'versao': versaoBase, 'dados': dados, 'estado': estado.name, 'dependeDe': dependeDe, 'motivo': motivo,
  };

  factory OperacaoLocal.deMapa(Map<String, dynamic> mapa) => OperacaoLocal(
    id: mapa['id'] as String, entidade: mapa['entidade'] as String, registroId: mapa['registro'] as String,
    tipo: TipoOperacaoLocal.values.byName(mapa['tipo'] as String), versaoBase: mapa['versao'] as int,
    dados: Map<String, Object?>.from(mapa['dados'] as Map),
    estado: EstadoOperacao.values.byName(mapa['estado'] as String? ?? 'pronta'),
    dependeDe: mapa['dependeDe'] as String?, motivo: mapa['motivo'] as String?,
  );
}

abstract interface class ArmazenamentoOperacoesOffline {
  List<OperacaoLocal> listarOperacoes();
  void salvarOperacao(OperacaoLocal operacao);
  void removerOperacao(String operacaoId);
}

final class FilaOperacoesOffline {
  FilaOperacoesOffline({ArmazenamentoOperacoesOffline? armazenamento})
    : _armazenamento = armazenamento;

  final ArmazenamentoOperacoesOffline? _armazenamento;
  final Map<String, OperacaoLocal> _operacoes = {};

  List<OperacaoLocal> get pendentes => List.unmodifiable(
    _armazenamento?.listarOperacoes() ?? _operacoes.values,
  );

  void adicionar(OperacaoLocal operacao) {
    final existente = pendentes.where((item) => item.id == operacao.id).firstOrNull;
    if (existente != null &&
        (existente.entidade != operacao.entidade ||
            existente.registroId != operacao.registroId ||
            existente.tipo != operacao.tipo ||
            existente.versaoBase != operacao.versaoBase ||
            !_mapasIguais(existente.dados, operacao.dados))) {
      throw StateError('UUID reutilizado para outra operação.');
    }
    if (existente != null) {
      return;
    }
    if (_armazenamento != null) {
      _armazenamento.salvarOperacao(operacao);
    } else {
      _operacoes[operacao.id] = operacao;
    }
  }

  void substituir(OperacaoLocal atual) {
    if (_armazenamento != null) {
      _armazenamento.salvarOperacao(atual);
    } else {
      _operacoes[atual.id] = atual;
    }
  }

  void confirmar(String operacaoId) {
    if (_armazenamento != null) {
      _armazenamento.removerOperacao(operacaoId);
    } else {
      _operacoes.remove(operacaoId);
    }
  }

  static bool _mapasIguais(Map<String, Object?> primeiro, Map<String, Object?> segundo) {
    if (primeiro.length != segundo.length) {
      return false;
    }
    for (final entrada in primeiro.entries) {
      if (!segundo.containsKey(entrada.key) || segundo[entrada.key] != entrada.value) {
        return false;
      }
    }
    return true;
  }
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
  Future<T> transacionar<T>(T Function() acao);
  int get cursor;
  RegistroLocal? obter(String entidade, String id);
  List<RegistroLocal> listar(String entidade);
  void salvar(RegistroLocal registro);
  void excluir(String entidade, String id);
  void atualizarCursor(int cursor);
}

final class BaseLocalEmMemoria extends EstadoBaseLocal {}

class EstadoBaseLocal implements BaseLocal, ArmazenamentoOperacoesOffline {
  final Map<String, OperacaoLocal> _fila = {};

  @override
  List<OperacaoLocal> listarOperacoes() => List.unmodifiable(_fila.values);
  @override
  void salvarOperacao(OperacaoLocal operacao) { _fila[operacao.id] = operacao; }
  @override
  void removerOperacao(String id) { _fila.remove(id); }

  String serializar() => jsonEncode({
    'cursor': _cursor,
    'fila': _fila.values.map((op) => op.serializar()).toList(),
    'registros': _registros.values.map((r) => {
      'entidade': r.entidade, 'id': r.id, 'versao': r.versao, 'dados': r.dados,
    }).toList(),
  });

  void restaurar(String conteudo) {
    final mapa = jsonDecode(conteudo) as Map<String, dynamic>;
    _cursor = mapa['cursor'] as int;
    _registros.clear();
    _fila.clear();
    for (final item in mapa['registros'] as List) {
      final r = item as Map<String, dynamic>;
      salvar(RegistroLocal(entidade: r['entidade'] as String, id: r['id'] as String,
        versao: r['versao'] as int, dados: Map<String, Object?>.from(r['dados'] as Map)));
    }
    for (final item in mapa['fila'] as List) {
      salvarOperacao(OperacaoLocal.deMapa(item as Map<String, dynamic>));
    }
  }

  @override
  Future<T> transacionar<T>(T Function() acao) async {
    final antes = serializar();
    try { return acao(); } catch (_) { restaurar(antes); rethrow; }
  }

  final Map<String, RegistroLocal> _registros = {};
  int _cursor = 0;

  @override
  int get cursor => _cursor;

  @override
  RegistroLocal? obter(String entidade, String id) =>
      _registros['$entidade|$id'];

  @override
  List<RegistroLocal> listar(String entidade) => _registros.values
      .where((registro) => registro.entidade == entidade)
      .toList(growable: false)
    ..sort((a, b) => a.id.compareTo(b.id));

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
    if (lote.cursor < _base.cursor || (lote.cursor == _base.cursor && lote.alteracoes.isNotEmpty)) {
      throw StateError('Lote atrasado ou incompatível com o cursor local.');
    }
    final vistos = <(String, String)>{};
    for (final a in lote.alteracoes) {
      if (a.entidade.isEmpty || a.registroId.isEmpty || a.versao < 1 ||
          !vistos.add((a.entidade, a.registroId))) {
        throw const FormatException('Alteração de sincronização inválida.');
      }
    }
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
