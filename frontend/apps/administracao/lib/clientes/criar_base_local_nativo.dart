import 'package:sincronizacao_offline/sincronizacao_offline.dart';

Future<BaseLocal> criarBaseLocalClientes(String escopo) async => BaseLocalSqlite.abrir(
  const String.fromEnvironment('CAMINHO_BASE_LOCAL_CLIENTES', defaultValue: 'portal_clientes.db'),
  escopo: escopo,
);
Future<void> fecharBaseLocalClientes(BaseLocal base) async => (base as BaseLocalSqlite).fechar();
