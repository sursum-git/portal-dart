import 'package:sincronizacao_offline/sincronizacao_offline.dart';
import 'package:sincronizacao_offline/base_local_indexada.dart';

Future<BaseLocal> criarBaseLocalClientes(String escopo) => BaseLocalIndexada.abrir(escopo);
Future<void> fecharBaseLocalClientes(BaseLocal base) => (base as BaseLocalIndexada).fechar();
