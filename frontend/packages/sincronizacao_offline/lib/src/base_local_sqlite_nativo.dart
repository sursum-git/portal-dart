import 'dart:convert';

import 'package:sqlite3/sqlite3.dart';

import '../sincronizacao_offline.dart';

final class BaseLocalSqlite implements BaseLocal, ArmazenamentoOperacoesOffline {
  BaseLocalSqlite._(this._banco);

  final Database _banco;

  static BaseLocalSqlite abrir(String caminho) {
    final base = BaseLocalSqlite._(sqlite3.open(caminho));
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
    _banco.execute(
      "INSERT OR IGNORE INTO estado_local (chave, valor_inteiro) VALUES ('cursor', 0)",
    );
  }

  @override
  int get cursor {
    final resultado = _banco.select(
      "SELECT valor_inteiro FROM estado_local WHERE chave = 'cursor'",
    );
    return resultado.isEmpty ? 0 : resultado.first['valor_inteiro'] as int;
  }

  @override
  RegistroLocal? obter(String entidade, String id) {
    final resultado = _banco.select(
      'SELECT entidade, id, versao, dados_json FROM registro_local '
      'WHERE entidade = ? AND id = ?',
      [entidade, id],
    );
    return resultado.isEmpty ? null : _registro(resultado.first);
  }

  @override
  List<RegistroLocal> listar(String entidade) => _banco
      .select(
        'SELECT entidade, id, versao, dados_json FROM registro_local '
        'WHERE entidade = ? ORDER BY id',
        [entidade],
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
      [registro.entidade, registro.id, registro.versao, jsonEncode(registro.dados)],
    );
  }

  @override
  void excluir(String entidade, String id) {
    _banco.execute(
      'DELETE FROM registro_local WHERE entidade = ? AND id = ?',
      [entidade, id],
    );
  }

  @override
  void atualizarCursor(int cursor) {
    if (cursor < this.cursor) {
      throw StateError('Cursor não pode retroceder.');
    }
    _banco.execute(
      "UPDATE estado_local SET valor_inteiro = ? WHERE chave = 'cursor'",
      [cursor],
    );
  }

  @override
  List<OperacaoLocal> listarOperacoes() => _banco
      .select(
        'SELECT id, entidade, registro_id, tipo, versao_base, dados_json '
        'FROM operacao_local ORDER BY rowid',
      )
      .map(
        (linha) => OperacaoLocal(
          id: linha['id'] as String,
          entidade: linha['entidade'] as String,
          registroId: linha['registro_id'] as String,
          tipo: TipoOperacaoLocal.values.byName(linha['tipo'] as String),
          versaoBase: linha['versao_base'] as int,
          dados: _mapa(linha['dados_json'] as String),
        ),
      )
      .toList(growable: false);

  @override
  void salvarOperacao(OperacaoLocal operacao) {
    _banco.execute(
      '''
      INSERT OR IGNORE INTO operacao_local
        (id, entidade, registro_id, tipo, versao_base, dados_json)
      VALUES (?, ?, ?, ?, ?, ?)
      ''',
      [
        operacao.id,
        operacao.entidade,
        operacao.registroId,
        operacao.tipo.name,
        operacao.versaoBase,
        jsonEncode(operacao.dados),
      ],
    );
  }

  @override
  void removerOperacao(String operacaoId) {
    _banco.execute('DELETE FROM operacao_local WHERE id = ?', [operacaoId]);
  }

  void fechar() => _banco.close();

  static RegistroLocal _registro(Row linha) => RegistroLocal(
    entidade: linha['entidade'] as String,
    id: linha['id'] as String,
    versao: linha['versao'] as int,
    dados: _mapa(linha['dados_json'] as String),
  );

  static Map<String, Object?> _mapa(String json) =>
      Map<String, Object?>.from(jsonDecode(json) as Map);
}
