import 'package:clientes/clientes.dart';
import 'package:componentes_visuais/componentes_visuais.dart';
import 'package:material_ui/material_ui.dart';

class SubcadastrosCliente extends StatelessWidget {
  const SubcadastrosCliente({super.key, required this.grupo, required this.controlador, required this.cliente});
  final String grupo;
  final ControladorClientes controlador;
  final ModeloCliente? cliente;

  @override
  Widget build(BuildContext context) => AnimatedBuilder(animation: controlador, builder: (context, _) {
    final atual = controlador.clientes.where((c) => c.id == cliente?.id).firstOrNull ?? cliente;
    if (atual == null) return const Center(child: Text('Salve o cadastro para adicionar registros.'));
    return ListView(padding: EdgeInsets.all(context.tokensVisuais.espacamentoMedio), children: [
      Align(alignment: Alignment.centerLeft, child: TextButton.icon(icon: const Icon(Icons.add),
        label: const Text('Adicionar'), onPressed: () => _abrir(context, atual.id, 'adicionar', null))),
      for (final item in atual.filhos(grupo)) Card(child: Column(children: [
        ListTile(title: Text((item['valor'] ?? item['logradouro'] ?? '').toString()),
          subtitle: Text([item['meio'], item['origem'], item['inicioEm'], item['fimEm']].whereType<String>().join(' · '))),
        AcoesSubcadastro(grupo: grupo, item: item, agir: (acao) => _abrir(context, atual.id, acao, item)),
      ])),
    ]);
  });

  Future<void> _abrir(BuildContext context, String id, String acao, Map<String,Object?>? item) async {
    final dados = await showDialog<Map<String,Object?>>(context: context,
      builder: (_) => _FormularioFilho(grupo: grupo, acao: acao, item: item));
    if (dados == null || !context.mounted) return;
    try {
      await controlador.alterarFilho(id, grupo, acao, item?['id'] as String?, dados);
      if (context.mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(
        content: Text(controlador.mensagemErro ?? 'Alteração registrada.')));
    } catch (e) {
      if (context.mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
    }
  }
}

class AcoesSubcadastro extends StatelessWidget {
  const AcoesSubcadastro({super.key, required this.grupo, required this.item, required this.agir});
  final String grupo;
  final Map<String,Object?> item;
  final void Function(String) agir;
  @override
  Widget build(BuildContext context) => Wrap(children: [
    IconButton(tooltip: 'Corrigir', onPressed: () => agir('corrigir'), icon: const Icon(Icons.edit)),
    IconButton(tooltip: 'Substituir', onPressed: () => agir('substituir'), icon: const Icon(Icons.swap_horiz)),
    if (grupo != 'documentos') TextButton(onPressed: () => agir('preferir'),
      child: Text(grupo == 'contatos' ? 'Definir principal' : 'Definir padrão')),
  ]);
}

class _FormularioFilho extends StatefulWidget {
  const _FormularioFilho({required this.grupo, required this.acao, required this.item});
  final String grupo, acao;
  final Map<String,Object?>? item;
  @override
  State<_FormularioFilho> createState() => _FormularioFilhoState();
}

class _FormularioFilhoState extends State<_FormularioFilho> {
  final _form = GlobalKey<FormState>();
  final _valores = <String,String>{};
  static const _rotulos = {
    'valor':'Valor', 'tipoDocumentoId':'ID do tipo de documento', 'paisId':'ID do país',
    'logradouro':'Logradouro', 'numero':'Número (vazio para sem número)', 'meio':'Meio de contato',
    'inicioEm':'Início de vigência (ISO 8601)', 'tipoId':'ID do tipo ou finalidade',
    'tipos':'Tipos de endereço (IDs separados por vírgula)',
    'finalidades':'Finalidades (IDs separados por vírgula)',
    'aplicativosComunicacaoIds':'Aplicativos (IDs separados por vírgula)',
  };

  List<String> get _campos {
    if (widget.acao == 'preferir') return ['tipoId'];
    final inclui = widget.acao != 'corrigir';
    return [
      if (widget.grupo == 'documentos') ...[if (inclui) 'tipoDocumentoId', 'valor'],
      if (widget.grupo == 'enderecos') ...['logradouro','numero','paisId', if (inclui) 'tipos'],
      if (widget.grupo == 'contatos') ...['meio','valor', if (inclui) ...['finalidades','aplicativosComunicacaoIds']],
      if (inclui) 'inicioEm',
    ];
  }

  String _inicial(String chave) {
    if (chave == 'inicioEm') return DateTime.now().toUtc().toIso8601String();
    final valor = widget.item?[chave];
    if (valor is List) return valor.map((v) => v is Map ? v['tipoId'] ?? v['tipoContatoId'] : v).join(', ');
    return valor?.toString() ?? '';
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
    title: Text('${widget.acao} · ${widget.grupo}'),
    content: SingleChildScrollView(child: Form(key: _form, child: Column(mainAxisSize: MainAxisSize.min,
      children: [for (final campo in _campos) TextFormField(
        initialValue: _inicial(campo), maxLength: switch(campo) {'valor' || 'logradouro' => 255, 'meio' => 80, 'numero' => 32, _ => null},
        decoration: InputDecoration(labelText: _rotulos[campo]), onSaved: (v) => _valores[campo] = v?.trim() ?? '',
        validator: (v) {
          final texto = v?.trim() ?? '';
          if (['numero','tipos','finalidades','aplicativosComunicacaoIds'].contains(campo)) return null;
          if (texto.isEmpty) return 'Campo obrigatório.';
          if (campo == 'inicioEm' && DateTime.tryParse(texto) == null) return 'Informe data e hora válidas.';
          return null;
        })]))),
    actions: [
      TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancelar')),
      TextButton(onPressed: _confirmar, child: const Text('Confirmar')),
    ]);

  void _confirmar() {
    if (!_form.currentState!.validate()) return;
    _form.currentState!.save();
    final dados = <String,Object?>{};
    for (final entrada in _valores.entries) {
      final chave = entrada.key;
      final texto = entrada.value;
      if (['tipos','finalidades','aplicativosComunicacaoIds'].contains(chave)) {
        final ids = texto.split(',').map((s) => s.trim()).where((s) => s.isNotEmpty);
        // A substituição preserva as preferências temporais quando os vínculos não mudam.
        if (widget.acao == 'substituir' && texto == _inicial(chave) && widget.grupo == 'contatos') continue;
        dados[chave] = ids.map<Object>((id) => switch(chave) {
          'tipos' => {'tipoId': id, 'padrao': false},
          'finalidades' => {'tipoContatoId': id, 'principal': false}, _ => id}).toList();
      } else if (chave == 'numero') {
        dados['numero'] = texto.isEmpty ? null : texto; dados['semNumero'] = texto.isEmpty;
      } else if (chave == 'inicioEm') {
        dados[chave] = DateTime.parse(texto).toUtc().toIso8601String();
      } else {
        dados[chave] = texto;
      }
    }
    Navigator.pop(context, dados);
  }
}
