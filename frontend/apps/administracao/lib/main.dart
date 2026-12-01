import 'dart:async';

import 'package:clientes/clientes.dart';
import 'package:componentes_visuais/componentes_visuais.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:sincronizacao_offline/sincronizacao_offline.dart';

import 'clientes/criar_base_local.dart';
import 'clientes/pagina_clientes.dart';

void main() {
  const enderecoApi = String.fromEnvironment(
    'URL_API',
    defaultValue: 'http://localhost:8080',
  );
  const token = String.fromEnvironment('TOKEN_ACESSO');
  const unidadeId = String.fromEnvironment('UNIDADE_ID');
  final clienteHttp = http.Client();
  final baseLocal = criarBaseLocalClientes();
  final fila = FilaOperacoesOffline(
    armazenamento: baseLocal is ArmazenamentoOperacoesOffline
        ? baseLocal as ArmazenamentoOperacoesOffline
        : null,
  );
  final controlador = ControladorClientes(
    RepositorioClientes(
      baseLocal: baseLocal,
      fila: fila,
      remoto: ClienteApiClientes(
        clienteHttp: clienteHttp,
        enderecoBase: Uri.parse(enderecoApi),
        tokenAcesso: () => token,
        unidadeId: unidadeId,
      ),
    ),
  );

  runApp(
    AplicacaoAdministracao(
      controladorClientes: controlador,
      clienteHttp: clienteHttp,
    ),
  );
}

class AplicacaoAdministracao extends StatefulWidget {
  const AplicacaoAdministracao({
    super.key,
    required this.controladorClientes,
    required this.clienteHttp,
  });

  final ControladorClientes controladorClientes;
  final http.Client clienteHttp;

  @override
  State<AplicacaoAdministracao> createState() => _AplicacaoAdministracaoState();
}

class _AplicacaoAdministracaoState extends State<AplicacaoAdministracao> {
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
    unawaited(_carregarTema());
    _atualizador = Timer.periodic(
      const Duration(seconds: 5),
      (_) => _carregarTema(),
    );
  }

  @override
  void dispose() {
    _atualizador?.cancel();
    widget.clienteHttp.close();
    widget.controladorClientes.dispose();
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
    return MaterialApp(
      debugShowCheckedModeBanner: false,
      title: 'Administração do portal',
      theme: TemaVisual.criar(_tokens),
      home: PaginaClientes(controlador: widget.controladorClientes),
    );
  }
}
