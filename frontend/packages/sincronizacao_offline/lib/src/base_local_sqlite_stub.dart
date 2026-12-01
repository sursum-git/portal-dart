import '../sincronizacao_offline.dart';

final class BaseLocalSqlite implements BaseLocal, ArmazenamentoOperacoesOffline {
  BaseLocalSqlite._();

  static BaseLocalSqlite abrir(String caminho, {String escopo = ''}) {
    throw UnsupportedError(
      'SQLite web exige inicialização WASM/IndexedDB específica da aplicação.',
    );
  }

  Never _indisponivel() => throw UnsupportedError('BaseLocalSqlite indisponível nesta plataforma.');

  @override
  Future<T> transacionar<T>(T Function() acao) => _indisponivel();
  @override
  int get cursor => _indisponivel();
  @override
  RegistroLocal? obter(String entidade, String id) => _indisponivel();
  @override
  List<RegistroLocal> listar(String entidade) => _indisponivel();
  @override
  void salvar(RegistroLocal registro) => _indisponivel();
  @override
  void excluir(String entidade, String id) => _indisponivel();
  @override
  void atualizarCursor(int cursor) => _indisponivel();
  @override
  List<OperacaoLocal> listarOperacoes() => _indisponivel();
  @override
  void salvarOperacao(OperacaoLocal operacao) => _indisponivel();
  @override
  void removerOperacao(String operacaoId) => _indisponivel();
  void fechar() => _indisponivel();
}
