import 'dart:async';

import 'package:clientes/clientes.dart';
import 'package:componentes_visuais/componentes_visuais.dart';
import 'package:material_ui/material_ui.dart';

import 'pagina_edicao_cliente.dart';

class PaginaClientes extends StatefulWidget {
  const PaginaClientes({super.key, required this.controlador});

  final ControladorClientes controlador;

  @override
  State<PaginaClientes> createState() => _PaginaClientesState();
}

class _PaginaClientesState extends State<PaginaClientes> {
  @override
  void initState() {
    super.initState();
    unawaited(widget.controlador.carregar());
  }

  @override
  Widget build(BuildContext context) {
    final tokens = context.tokensVisuais;

    return Scaffold(
      appBar: AppBar(
        title: const Text('Clientes'),
        actions: [
          IconButton(
            tooltip: 'Sincronizar',
            onPressed: widget.controlador.sincronizar,
            icon: const Icon(Icons.sync),
          ),
        ],
      ),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => Navigator.of(context).push(
          MaterialPageRoute<void>(
            builder: (_) => PaginaEdicaoCliente(controlador: widget.controlador),
          ),
        ),
        icon: const Icon(Icons.add),
        label: const Text('Novo cliente'),
      ),
      body: AnimatedBuilder(
        animation: widget.controlador,
        builder: (context, _) {
          final clientes = widget.controlador.filtrados;
          return ListView(
            padding: EdgeInsets.all(tokens.espacamentoMedio),
            children: [
              TextField(
                key: const Key('busca-clientes'),
                onChanged: widget.controlador.aplicarFiltro,
                decoration: const InputDecoration(
                  labelText: 'Pesquisar',
                  prefixIcon: Icon(Icons.search),
                ),
              ),
              SizedBox(height: tokens.espacamentoMedio),
              ExpansionTile(title: const Text('Filtros'), children: [
                TextField(decoration: const InputDecoration(labelText: 'Documento'),
                  onChanged: (v) => widget.controlador.filtros(porDocumento: v)),
                TextField(decoration: const InputDecoration(labelText: 'Situação efetiva (ID)'),
                  onChanged: (v) => widget.controlador.filtros(porSituacao: v.trim())),
                if (widget.controlador.unidadeAtual.isNotEmpty)
                  SwitchListTile(title: const Text('Somente habilitados nesta unidade'),
                    value: widget.controlador.unidade.isNotEmpty,
                    onChanged: (v) => widget.controlador.filtros(porUnidade: v ? widget.controlador.unidadeAtual : '')),
                Wrap(children: [
                  for (final estado in EstadoLocalCliente.values)
                    FilterChip(label: Text(estado.name), selected: widget.controlador.sincronizacao == estado.name,
                      onSelected: (v) => widget.controlador.filtros(porSincronizacao: v ? estado.name : '')),
                ]),
              ]),
              if (widget.controlador.mensagemErro case final mensagem?)
                Card(
                  child: ListTile(
                    leading: Icon(
                      Icons.cloud_off,
                      color: Theme.of(context).colorScheme.error,
                    ),
                    title: Text(widget.controlador.bloqueado ? 'Sessão bloqueada' : 'Falha na sincronização'),
                    subtitle: Text(mensagem),
                  ),
                ),
              if (widget.controlador.carregando)
                const LinearProgressIndicator()
              else if (clientes.isEmpty)
                const Center(child: Text('Nenhum cliente encontrado.'))
              else
                ...clientes.map(
                  (cliente) => Card(
                    child: ListTile(
                      title: Text(cliente.nomeAbreviado),
                      subtitle: Text([cliente.razaoSocial, if (cliente.motivo != null) cliente.motivo!].join('\n')),
                      trailing: [EstadoLocalCliente.conflito, EstadoLocalCliente.rejeitado].contains(cliente.estadoLocal)
                        ? PopupMenuButton<bool>(tooltip: 'Resolver pendência',
                          onSelected: (local) async {
                            try { await widget.controlador.resolver(cliente.id, local); }
                            catch (e) { if (context.mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString()))); }
                          }, itemBuilder: (_) => const [
                            PopupMenuItem(value: false, child: Text('Usar cadastro do servidor')),
                            PopupMenuItem(value: true, child: Text('Reaplicar edição local')),
                          ]) : Chip(label: Text(_rotulo(cliente.situacaoIntegracao))),
                      onTap: () => Navigator.of(context).push(
                        MaterialPageRoute<void>(
                          builder: (_) => PaginaEdicaoCliente(
                            controlador: widget.controlador,
                            cliente: cliente,
                          ),
                        ),
                      ),
                    ),
                  ),
                ),
              SizedBox(height: tokens.espacamentoMedio * 5),
            ],
          );
        },
      ),
    );
  }

  String _rotulo(SituacaoIntegracaoCliente situacao) => switch (situacao) {
    SituacaoIntegracaoCliente.sincronizado => 'Sincronizado',
    SituacaoIntegracaoCliente.pendente => 'Pendente',
    SituacaoIntegracaoCliente.conflito => 'Conflito',
  };
}
