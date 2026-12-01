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
              if (widget.controlador.mensagemErro case final mensagem?)
                Card(
                  child: ListTile(
                    leading: Icon(
                      Icons.cloud_off,
                      color: Theme.of(context).colorScheme.error,
                    ),
                    title: const Text('Operando com os dados locais'),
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
                      subtitle: Text(cliente.razaoSocial),
                      trailing: Chip(label: Text(_rotulo(cliente.situacaoIntegracao))),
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
