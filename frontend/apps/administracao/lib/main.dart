import 'dart:async';

import 'package:clientes/clientes.dart';
import 'package:componentes_visuais/componentes_visuais.dart';
import 'package:flutter/services.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:sincronizacao_offline/sincronizacao_offline.dart';

import 'clientes/criar_base_local.dart';
import 'clientes/pagina_clientes.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  runApp(AplicacaoAdministracao(fonte: const SessaoDaPlataforma(), clienteHttp: http.Client()));
}

final class SessaoDaPlataforma implements ProvedorSessaoClientes {
  const SessaoDaPlataforma();
  static const _metodos = MethodChannel('portal/sessao');
  static const _eventos = EventChannel('portal/sessao/mudancas');
  @override
  Stream<void> get mudancas => _eventos.receiveBroadcastStream().map<void>((_) {});
  @override
  Future<SessaoClientes?> consultar() => _ler('consultar');
  @override
  Future<SessaoClientes?> renovar() => _ler('renovar');

  Future<SessaoClientes?> _ler(String metodo) async {
    final dados = await _metodos.invokeMapMethod<String,dynamic>(metodo);
    if (dados == null) return null;
    final origem = Uri.parse(dados['origem'] as String);
    final configurada = Uri.parse(const String.fromEnvironment('URL_API', defaultValue: 'http://localhost:8080'));
    if (origem.origin != configurada.origin) return null;
    return SessaoClientes(origem: origem, usuarioId: dados['usuarioId'] as String,
      contratanteId: dados['contratanteId'] as String, unidadeId: dados['unidadeId'] as String,
      vinculo: dados['vinculo'] as String, token: dados['token'] as String,
      expiraEm: DateTime.parse(dados['expiraEm'] as String));
  }
}

class AplicacaoAdministracao extends StatefulWidget {
  const AplicacaoAdministracao({super.key, required this.fonte, required this.clienteHttp});
  final ProvedorSessaoClientes fonte;
  final http.Client clienteHttp;
  @override
  State<AplicacaoAdministracao> createState() => _AplicacaoAdministracaoState();
}

class _AplicacaoAdministracaoState extends State<AplicacaoAdministracao> with WidgetsBindingObserver {
  late final GestorSessaoClientes _gestor = GestorSessaoClientes(widget.fonte);
  StreamSubscription<void>? _mudancas;
  String? _escopo, _erroBase;
  BaseLocal? _base;
  ControladorClientes? _controle;
  static const _enderecoTema = String.fromEnvironment(
    'URL_TEMA_VISUAL',
    defaultValue: 'http://localhost:8080/api/temas-visuais/portal-principal',
  );

  late final ServicoTemaVisualRemoto _servicoTema =
      ServicoTemaVisualRemoto(widget.clienteHttp);
  TokensVisuais _tokens = TemaVisual.padrao();
  int _versaoTema = 0;
  Timer? _atualizador;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _gestor.addListener(_sessaoMudou);
    _mudancas = widget.fonte.mudancas.listen((_) => _gestor.atualizar(), onError: (Object _) => _gestor.atualizar());
    unawaited(_gestor.atualizar());
    unawaited(_carregarTema());
    _atualizador = Timer.periodic(const Duration(seconds: 5), (_) => _carregarTema());
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) unawaited(_gestor.atualizar());
  }

  void _sessaoMudou() {
    final sessao = _gestor.atual;
    if (sessao?.escopo == _escopo) return;
    final antiga = _base;
    _controle?.dispose();
    _controle = null; _base = null; _erroBase = null; _escopo = sessao?.escopo;
    if (antiga != null) unawaited(fecharBaseLocalClientes(antiga));
    setState(() {});
    if (sessao != null) unawaited(_abrir(sessao));
  }

  Future<void> _abrir(SessaoClientes sessao) async {
    try {
      final escopo = sessao.escopo;
      final base = await criarBaseLocalClientes(escopo);
      if (!mounted || _gestor.atual?.escopo != escopo) { await fecharBaseLocalClientes(base); return; }
      final repositorio = RepositorioClientes(baseLocal: base, unidadeId: sessao.unidadeId,
        fila: FilaOperacoesOffline(armazenamento: base as ArmazenamentoOperacoesOffline),
        sessaoValida: () => mounted && _gestor.atual?.escopo == escopo,
        aoBloquear: () => _gestor.bloquear(escopo),
        remoto: ClienteApiClientes(clienteHttp: widget.clienteHttp, enderecoBase: sessao.origem,
          tokenAcesso: () => _gestor.tokenPara(escopo), unidadeId: sessao.unidadeId));
      if (repositorio.bloqueado) {
        await fecharBaseLocalClientes(base);
        if (mounted && _gestor.atual?.escopo == escopo) _gestor.bloquear(escopo);
        return;
      }
      setState(() { _base = base; _controle = ControladorClientes(repositorio); _erroBase = null; });
    } catch (_) {
      if (mounted && _gestor.atual?.escopo == sessao.escopo) {
        setState(() => _erroBase = 'Armazenamento persistente indisponível neste dispositivo.');
      }
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _mudancas?.cancel();
    _gestor.removeListener(_sessaoMudou);
    _gestor.dispose();
    _atualizador?.cancel();
    _controle?.dispose();
    if (_base != null) unawaited(fecharBaseLocalClientes(_base!));
    widget.clienteHttp.close();
    super.dispose();
  }

  Future<void> _carregarTema() async {
    try {
      final configuracao = await _servicoTema.consultar(Uri.parse(_enderecoTema));
      if (!mounted || configuracao == null || configuracao.versao <= _versaoTema) {
        return;
      }
      setState(() {
        _tokens = configuracao.tokens;
        _versaoTema = configuracao.versao;
      });
    } on Object {
      // O cadastro continua utilizável com o tema local e os dados offline.
    }
  }

  @override
  Widget build(BuildContext context) {
    final sessao = _gestor.atual;
    return MaterialApp(key: ValueKey(_escopo), debugShowCheckedModeBanner: false,
      title: 'Administração do portal', theme: TemaVisual.criar(_tokens),
      home: sessao == null ? Scaffold(body: Center(child: Column(mainAxisSize: MainAxisSize.min, children: [
        const Text('Inicie uma sessão para acessar Clientes.'),
        TextButton(onPressed: _gestor.atualizar, child: const Text('Verificar sessão')),
      ]))) : _controle != null ? PaginaClientes(controlador: _controle!) :
        Scaffold(body: Center(child: _erroBase == null ? const CircularProgressIndicator() :
          Column(mainAxisSize: MainAxisSize.min, children: [Text(_erroBase!),
            TextButton(onPressed: () => _abrir(sessao), child: const Text('Tentar novamente'))]))));
  }
}
