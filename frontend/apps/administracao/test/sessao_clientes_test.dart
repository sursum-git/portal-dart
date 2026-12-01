import 'package:clientes/clientes.dart';
import 'package:flutter_test/flutter_test.dart';

final class OrigemSessao implements ProvedorSessaoClientes {
  SessaoClientes? sessao;
  int renovacoes = 0;
  @override
  Future<SessaoClientes?> consultar() async => sessao;
  @override
  Future<SessaoClientes?> renovar() async { renovacoes++; return sessao; }
  @override
  Stream<void> get mudancas => const Stream.empty();
}

void main() {
  test('expiração bloqueia e renovação preserva a identidade completa', () async {
    final fonte = OrigemSessao();
    final agora = DateTime.utc(2026, 1, 1);
    final gestor = GestorSessaoClientes(fonte, agora: () => agora);
    addTearDown(gestor.dispose);
    await gestor.atualizar();
    expect(gestor.atual, isNull);
    SessaoClientes credencial(String usuario, int minutos) => SessaoClientes(
      origem: Uri.parse('https://api.example.test'), usuarioId: usuario, contratanteId: 'c',
      unidadeId: 'a', vinculo: 'login', token: 'temporario-de-teste',
      expiraEm: agora.add(Duration(minutes: minutos)));
    fonte.sessao = credencial('u1', 10);
    await gestor.atualizar();
    final escopo = gestor.atual!.escopo;
    expect(await gestor.tokenPara(escopo), 'temporario-de-teste');
    fonte.sessao = credencial('u2', 10);
    await gestor.atualizar();
    await expectLater(gestor.tokenPara(escopo), throwsA(isA<FalhaClienteRemoto>()));
    fonte.sessao = credencial('u2', -1);
    await gestor.atualizar();
    expect(fonte.renovacoes, 1);
    expect(gestor.atual, isNull);
  });
}
