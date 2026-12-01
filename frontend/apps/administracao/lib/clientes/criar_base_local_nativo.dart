import 'package:sincronizacao_offline/sincronizacao_offline.dart';

BaseLocal criarBaseLocalClientes() => BaseLocalSqlite.abrir(
  const String.fromEnvironment(
    'CAMINHO_BASE_LOCAL_CLIENTES',
    defaultValue: 'portal_clientes.db',
  ),
);
