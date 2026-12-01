import 'package:clientes/clientes.dart';
import 'subcadastros_cliente.dart';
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
  String? _erroSalvar;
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
                  maxLength: 160,
                  decoration: InputDecoration(
                    labelText: 'Nome abreviado',
                    errorText: _erroNome,
                  ),
                ),
                SizedBox(height: tokens.espacamentoMedio),
                TextField(
                  key: const Key('cliente-razao-social'),
                  controller: _razao,
                  maxLength: 255,
                  decoration: InputDecoration(
                    labelText: 'Razão social',
                    errorText: _erroRazao,
                  ),
                ),
                SizedBox(height: tokens.espacamentoMedio),
                TextField(
                  controller: _codigo,
                  maxLength: 120,
                  decoration: const InputDecoration(
                    labelText: 'Código ERP padrão',
                    helperText: 'Cada unidade pode possuir um valor de exceção.',
                  ),
                ),
                SizedBox(height: tokens.espacamentoMedio),
                if (_erroSalvar != null) Text(_erroSalvar!, style: TextStyle(color: Theme.of(context).colorScheme.error)),
                if (widget.cliente case final c?)
                  ListTile(title: Text('Código ERP efetivo: ${c.codigoEfetivo(widget.controlador.unidadeAtual) ?? 'Pendente'}'),
                    subtitle: Text(c.vinculo(widget.controlador.unidadeAtual)?['codigoErpExcecao'] == null
                      ? 'Origem: cadastro mestre' : 'Origem: exceção da unidade')),
                if (widget.cliente case final c?)
                  ListTile(title: Text('Situação efetiva: ${c.situacaoEfetiva(widget.controlador.unidadeAtual)}'),
                    subtitle: Text(c.vinculo(widget.controlador.unidadeAtual)?['situacaoExcecaoId'] == null
                      ? 'Origem: cadastro mestre' : 'Origem: exceção da unidade')),
                Card(
                  child: ListTile(
                    title: const Text('Situação de integração'),
                    subtitle: Text(_rotulo(widget.cliente?.situacaoErp)),
                  ),
                ),
              ],
            ),
            for (final grupo in ['documentos','enderecos','contatos'])
              SubcadastrosCliente(grupo: grupo, controlador: widget.controlador, cliente: widget.cliente),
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
    try {
      final cliente = atual?.copiar(nomeAbreviado: nome, razaoSocial: razao,
        codigoErpPadrao: _codigo.text.trim().isEmpty ? null : _codigo.text.trim()) ??
        ModeloCliente(id: '', nomeAbreviado: nome, razaoSocial: razao,
          codigoErpPadrao: _codigo.text.trim().isEmpty ? null : _codigo.text.trim(),
          situacaoPadraoId: '', versao: 0, situacaoIntegracao: SituacaoIntegracaoCliente.pendente);
      await widget.controlador.salvar(cliente);
      if (mounted && Navigator.of(context).canPop()) Navigator.of(context).pop();
    } catch (erro) {
      if (mounted) setState(() => _erroSalvar = erro.toString());
    } finally {
      if (mounted) setState(() => _salvando = false);
    }
  }

  String _rotulo(SituacaoIntegracaoCliente? situacao) => switch (situacao) {
    SituacaoIntegracaoCliente.sincronizado => 'Sincronizado',
    SituacaoIntegracaoCliente.pendente => 'Pendente',
    SituacaoIntegracaoCliente.conflito => 'Conflito',
    null => 'Ainda não sincronizado',
  };
}
