import 'dart:convert';

import 'package:sqlite3/sqlite3.dart';

import '../sincronizacao_offline.dart';

final class BaseLocalSqlite implements BaseLocal, ArmazenamentoOperacoesOffline {
  BaseLocalSqlite._(this._banco, this._escopo);

  final String _escopo;

  final Database _banco;

  static BaseLocalSqlite abrir(String caminho, {String escopo = ''}) {
    final base = BaseLocalSqlite._(sqlite3.open(caminho), escopo);
    base._migrar();
    return base;
  }

  void _migrar() {
    _banco.execute('PRAGMA journal_mode = WAL');
    _banco.execute('''
      CREATE TABLE IF NOT EXISTS estado_local (
        chave TEXT PRIMARY KEY,
        valor_inteiro INTEGER NOT NULL
      )
    ''');
    _banco.execute('''
      CREATE TABLE IF NOT EXISTS registro_local (
        entidade TEXT NOT NULL,
        id TEXT NOT NULL,
        versao INTEGER NOT NULL,
        dados_json TEXT NOT NULL,
        PRIMARY KEY (entidade, id)
      )
    ''');
    _banco.execute('''
      CREATE TABLE IF NOT EXISTS operacao_local (
        id TEXT PRIMARY KEY,
        entidade TEXT NOT NULL,
        registro_id TEXT NOT NULL,
        tipo TEXT NOT NULL,
        versao_base INTEGER NOT NULL,
        dados_json TEXT NOT NULL
      )
    ''');
    _banco.execute('''
      CREATE TABLE IF NOT EXISTS operacao_escopo (
        escopo TEXT NOT NULL, id TEXT NOT NULL, carga TEXT NOT NULL, PRIMARY KEY(escopo,id)
      )
    ''');
    // O legado não registrava identidade. Continua acessível somente ao consumidor sem escopo.
    _banco.execute("""
      INSERT OR IGNORE INTO operacao_escopo (escopo,id,carga)
      SELECT '', id, json_object('id',id,'entidade',entidade,'registro',registro_id,'tipo',tipo,
        'versao',versao_base,'dados',json(dados_json)) FROM operacao_local
      WHERE NOT EXISTS (SELECT 1 FROM estado_local WHERE chave = 'migracao_fila_2')
    """);
    _banco.execute("INSERT OR IGNORE INTO estado_local VALUES ('migracao_fila_2',1)");
    _banco.execute('INSERT OR IGNORE INTO estado_local (chave, valor_inteiro) VALUES (?, 0)', [_cursorChave]);
  }

  String get _cursorChave => _escopo.isEmpty ? 'cursor' : jsonEncode([_escopo, 'cursor']);
  String _entidade(String nome) => _escopo.isEmpty ? nome : jsonEncode([_escopo, nome]);

  @override
  Future<T> transacionar<T>(T Function() acao) async {
    _banco.execute('BEGIN IMMEDIATE');
    try {
      final resultado = acao();
      _banco.execute('COMMIT');
      return resultado;
    } catch (_) {
      _banco.execute('ROLLBACK');
      rethrow;
    }
  }

  @override
  int get cursor {
    final resultado = _banco.select(
      'SELECT valor_inteiro FROM estado_local WHERE chave = ?', [_cursorChave],
    );
    return resultado.isEmpty ? 0 : resultado.first['valor_inteiro'] as int;
  }

  @override
  RegistroLocal? obter(String entidade, String id) {
    final resultado = _banco.select(
      'SELECT entidade, id, versao, dados_json FROM registro_local '
      'WHERE entidade = ? AND id = ?',
      [_entidade(entidade), id],
    );
    return resultado.isEmpty ? null : _registro(resultado.first);
  }

  @override
  List<RegistroLocal> listar(String entidade) => _banco
      .select(
        'SELECT entidade, id, versao, dados_json FROM registro_local '
        'WHERE entidade = ? ORDER BY id',
        [_entidade(entidade)],
      )
      .map(_registro)
      .toList(growable: false);

  @override
  void salvar(RegistroLocal registro) {
    _banco.execute(
      '''
      INSERT INTO registro_local (entidade, id, versao, dados_json)
      VALUES (?, ?, ?, ?)
      ON CONFLICT (entidade, id) DO UPDATE SET
        versao = excluded.versao,
        dados_json = excluded.dados_json
      WHERE registro_local.versao <= excluded.versao
      ''',
      [_entidade(registro.entidade), registro.id, registro.versao, jsonEncode(registro.dados)],
    );
  }

  @override
  void excluir(String entidade, String id) {
    _banco.execute(
      'DELETE FROM registro_local WHERE entidade = ? AND id = ?',
      [_entidade(entidade), id],
    );
  }

  @override
  void atualizarCursor(int cursor) {
    if (cursor < this.cursor) {
      throw StateError('Cursor não pode retroceder.');
    }
    _banco.execute(
      'UPDATE estado_local SET valor_inteiro = ? WHERE chave = ?',
      [cursor, _cursorChave],
    );
  }

  @override
  List<OperacaoLocal> listarOperacoes() => _banco
      .select('SELECT carga FROM operacao_escopo WHERE escopo = ? ORDER BY rowid', [_escopo])
      .map((r) => OperacaoLocal.deMapa(jsonDecode(r['carga'] as String) as Map<String, dynamic>))
      .toList(growable: false);

  @override
  void salvarOperacao(OperacaoLocal operacao) {
    _banco.execute('INSERT INTO operacao_escopo (escopo,id,carga) VALUES (?,?,?) '
        'ON CONFLICT(escopo,id) DO UPDATE SET carga = excluded.carga',
        [_escopo, operacao.id, jsonEncode(operacao.serializar())]);
  }

  @override
  void removerOperacao(String operacaoId) {
    _banco.execute('DELETE FROM operacao_escopo WHERE escopo = ? AND id = ?', [_escopo, operacaoId]);
  }

  void fechar() => _banco.close();

  RegistroLocal _registro(Row linha) => RegistroLocal(
    entidade: _escopo.isEmpty ? linha['entidade'] as String : (jsonDecode(linha['entidade'] as String) as List).last as String,
    id: linha['id'] as String,
    versao: linha['versao'] as int,
    dados: _mapa(linha['dados_json'] as String),
  );

  static Map<String, Object?> _mapa(String json) =>
      Map<String, Object?>.from(jsonDecode(json) as Map);
}
