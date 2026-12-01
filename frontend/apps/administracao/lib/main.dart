import 'dart:async';

import 'package:componentes_visuais/componentes_visuais.dart';
import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;

void main() {
  runApp(const AplicacaoAdministracao());
}

class AplicacaoAdministracao extends StatefulWidget {
  const AplicacaoAdministracao({super.key});

  @override
  State<AplicacaoAdministracao> createState() => _AplicacaoAdministracaoState();
}

class _AplicacaoAdministracaoState extends State<AplicacaoAdministracao> {
  static const _enderecoTema = String.fromEnvironment(
    'URL_TEMA_VISUAL',
    defaultValue: 'http://localhost:8080/api/temas-visuais/portal-principal',
  );

  final _clienteHttp = http.Client();
  late final ServicoTemaVisualRemoto _servicoTema = ServicoTemaVisualRemoto(_clienteHttp);
  TokensVisuais _tokens = TemaVisual.padrao();
  int _versaoTema = 0;
  Timer? _atualizador;

  @override
  void initState() {
    super.initState();
    _carregarTema();
    _atualizador = Timer.periodic(const Duration(seconds: 5), (_) => _carregarTema());
  }

  @override
  void dispose() {
    _atualizador?.cancel();
    _clienteHttp.close();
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
      // Mantém o tema padrão quando a API estiver indisponível na prévia local.
    }
  }

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      debugShowCheckedModeBanner: false,
      title: 'Pré-visualização do tema',
      theme: TemaVisual.criar(_tokens),
      home: PaginaPreVisualizacaoTema(versaoTema: _versaoTema),
    );
  }
}

class PaginaPreVisualizacaoTema extends StatelessWidget {
  const PaginaPreVisualizacaoTema({super.key, required this.versaoTema});

  final int versaoTema;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(
          versaoTema == 0
              ? 'Tema visual — padrão local'
              : 'Tema visual — versão $versaoTema',
        ),
      ),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 620),
          child: ListView(
            padding: const EdgeInsets.all(24),
            children: [
              Text('Componentes compartilhados', style: Theme.of(context).textTheme.headlineSmall),
              const SizedBox(height: 20),
              const TextField(decoration: InputDecoration(labelText: 'Exemplo de campo')),
              const SizedBox(height: 16),
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(20),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('Cartão padrão', style: Theme.of(context).textTheme.titleMedium),
                      const SizedBox(height: 8),
                      const Text('Os tokens semânticos definem cor, espaçamento e raio.'),
                      const SizedBox(height: 16),
                      Wrap(
                        spacing: 12,
                        runSpacing: 12,
                        children: [
                          FilledButton(onPressed: () {}, child: const Text('Ação principal')),
                          FilledButton(onPressed: null, child: const Text('Desabilitada')),
                          OutlinedButton(onPressed: () {}, child: const Text('Secundária')),
                        ],
                      ),
                    ],
                  ),
                ),
              ),
              const SizedBox(height: 16),
              const _MensagemErro(),
            ],
          ),
        ),
      ),
    );
  }
}

class _MensagemErro extends StatelessWidget {
  const _MensagemErro();

  @override
  Widget build(BuildContext context) {
    return DecoratedBox(
      decoration: BoxDecoration(
        color: Theme.of(context).colorScheme.errorContainer,
        borderRadius: BorderRadius.circular(TemaVisual.padrao().raioPequeno),
      ),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Text(
          'Exemplo de mensagem de erro',
          style: TextStyle(color: Theme.of(context).colorScheme.onErrorContainer),
        ),
      ),
    );
  }
}
