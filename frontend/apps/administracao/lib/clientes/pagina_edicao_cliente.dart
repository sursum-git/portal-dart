import 'package:clientes/clientes.dart';
import 'package:componentes_visuais/componentes_visuais.dart';
import 'package:material_ui/material_ui.dart';

class PaginaEdicaoCliente extends StatefulWidget {
  const PaginaEdicaoCliente({
    super.key,
    required this.controlador,
    this.cliente,
  });

  final ControladorClientes controlador;
  final ModeloCliente? cliente;

  @override
  State<PaginaEdicaoCliente> createState() => _PaginaEdicaoClienteState();
}

class _PaginaEdicaoClienteState extends State<PaginaEdicaoCliente> {
  late final TextEditingController _nome = TextEditingController(
    text: widget.cliente?.nomeAbreviado,
  );
  late final TextEditingController _razao = TextEditingController(
    text: widget.cliente?.razaoSocial,
  );
  late final TextEditingController _codigo = TextEditingController(
    text: widget.cliente?.codigoErpPadrao,
  );
  String? _erroNome;
  String? _erroRazao;
  bool _salvando = false;

  @override
  void dispose() {
    _nome.dispose();
    _razao.dispose();
    _codigo.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final tokens = context.tokensVisuais;

    return DefaultTabController(
      length: 4,
      child: Scaffold(
        appBar: AppBar(
          title: Text(widget.cliente == null ? 'Novo cliente' : 'Editar cliente'),
          bottom: const TabBar(
            isScrollable: true,
            tabs: [
              Tab(text: 'Dados gerais'),
              Tab(text: 'Documentos'),
              Tab(text: 'Endereços'),
              Tab(text: 'Contatos'),
            ],
          ),
          actions: [
            TextButton(
              onPressed: _salvando ? null : _salvar,
              child: const Text('Salvar'),
            ),
          ],
        ),
        body: TabBarView(
          children: [
            ListView(
              padding: EdgeInsets.all(tokens.espacamentoMedio),
              children: [
                TextField(
                  key: const Key('cliente-nome-abreviado'),
                  controller: _nome,
                  decoration: InputDecoration(
                    labelText: 'Nome abreviado',
                    errorText: _erroNome,
                  ),
                ),
                SizedBox(height: tokens.espacamentoMedio),
                TextField(
                  key: const Key('cliente-razao-social'),
                  controller: _razao,
                  decoration: InputDecoration(
                    labelText: 'Razão social',
                    errorText: _erroRazao,
                  ),
                ),
                SizedBox(height: tokens.espacamentoMedio),
                TextField(
                  controller: _codigo,
                  decoration: const InputDecoration(
                    labelText: 'Código ERP padrão',
                    helperText: 'Cada unidade pode possuir um valor de exceção.',
                  ),
                ),
                SizedBox(height: tokens.espacamentoMedio),
                Card(
                  child: ListTile(
                    title: const Text('Situação de integração'),
                    subtitle: Text(_rotulo(widget.cliente?.situacaoIntegracao)),
                  ),
                ),
              ],
            ),
            _AbaVazia(
              icone: Icons.badge_outlined,
              titulo: 'Documentos',
              mensagem: 'CNPJ e demais documentos, com histórico de vigência.',
            ),
            _AbaVazia(
              icone: Icons.location_on_outlined,
              titulo: 'Endereços',
              mensagem: 'Endereços fiscal, cobrança e entrega, incluindo padrões por tipo.',
            ),
            _AbaVazia(
              icone: Icons.contact_phone_outlined,
              titulo: 'Contatos',
              mensagem: 'Meios de contato, finalidades e aplicativos de comunicação.',
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _salvar() async {
    final nome = _nome.text.trim();
    final razao = _razao.text.trim();
    setState(() {
      _erroNome = nome.isEmpty ? 'Nome abreviado é obrigatório.' : null;
      _erroRazao = razao.isEmpty ? 'Razão social é obrigatória.' : null;
    });
    if (_erroNome != null || _erroRazao != null) {
      return;
    }

    setState(() => _salvando = true);
    final atual = widget.cliente;
    await widget.controlador.salvar(
      ModeloCliente(
        id: atual?.id ?? '',
        nomeAbreviado: nome,
        razaoSocial: razao,
        codigoErpPadrao: _codigo.text.trim().isEmpty ? null : _codigo.text.trim(),
        situacaoPadraoId: atual?.situacaoPadraoId ?? '',
        versao: atual?.versao ?? 0,
        situacaoIntegracao:
            atual?.situacaoIntegracao ?? SituacaoIntegracaoCliente.sincronizado,
      ),
    );
    if (mounted && Navigator.of(context).canPop()) {
      Navigator.of(context).pop();
    } else if (mounted) {
      setState(() => _salvando = false);
    }
  }

  String _rotulo(SituacaoIntegracaoCliente? situacao) => switch (situacao) {
    SituacaoIntegracaoCliente.sincronizado => 'Sincronizado',
    SituacaoIntegracaoCliente.pendente => 'Pendente',
    SituacaoIntegracaoCliente.conflito => 'Conflito',
    null => 'Ainda não sincronizado',
  };
}

class _AbaVazia extends StatelessWidget {
  const _AbaVazia({
    required this.icone,
    required this.titulo,
    required this.mensagem,
  });

  final IconData icone;
  final String titulo;
  final String mensagem;

  @override
  Widget build(BuildContext context) {
    final tokens = context.tokensVisuais;
    return Center(
      child: Card(
        margin: EdgeInsets.all(tokens.espacamentoMedio),
        child: Padding(
          padding: EdgeInsets.all(tokens.espacamentoMedio),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(icone, size: tokens.espacamentoMedio * 3),
              SizedBox(height: tokens.espacamentoPequeno),
              Text(titulo, style: Theme.of(context).textTheme.titleMedium),
              SizedBox(height: tokens.espacamentoPequeno),
              Text(mensagem, textAlign: TextAlign.center),
            ],
          ),
        ),
      ),
    );
  }
}
