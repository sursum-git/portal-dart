import 'package:sincronizacao_offline/sincronizacao_offline.dart';

import 'cliente_api_clientes.dart';
import 'modelo_cliente.dart';

final class RepositorioClientes {
  RepositorioClientes({
    required BaseLocal baseLocal,
    required FilaOperacoesOffline fila,
    required FonteRemotaClientes remoto,
    GeradorIdentificadorOffline? geradorIdentificador,
    this.sessaoValida, this.aoBloquear, this.unidadeId = '',
  }) : _baseLocal = baseLocal,
       _fila = fila,
       _remoto = remoto,
       _geradorIdentificador = geradorIdentificador ?? GeradorUuidV4();

  static const _entidade = 'cliente';

  final BaseLocal _baseLocal;
  final FilaOperacoesOffline _fila;
  final FonteRemotaClientes _remoto;
  final GeradorIdentificadorOffline _geradorIdentificador;

  final bool Function()? sessaoValida;
  final void Function()? aoBloquear;
  final String unidadeId;
  bool _bloqueado = false;
  Future<void>? _envio;
  bool ultimoEnvioConfirmado = false;
  bool get usaDelta => _remoto is FonteDeltaClientes;
  static const _marcaRevogacao = RegistroLocal(
    entidade: 'sessao_clientes', id: 'revogada', versao: 1, dados: {'revogada': true},
  );
  bool get bloqueado => _bloqueado || !(sessaoValida?.call() ?? true) ||
    _baseLocal.obter(_marcaRevogacao.entidade, _marcaRevogacao.id) != null;

  Future<void> _revogar() async {
    if (_bloqueado) return;
    _bloqueado = true;
    try {
      await _baseLocal.transacionar(() => _baseLocal.salvar(_marcaRevogacao));
    } finally {
      aoBloquear?.call();
    }
  }
  void _autorizar() {
    if (bloqueado) throw const FalhaClienteRemoto(403, 'Sessão bloqueada.');
  }

  List<ModeloCliente> listar() {
    if (bloqueado) return [];
    final clientes = _baseLocal.listar(_entidade)
      .map((registro) => ModeloCliente.fromJson(registro.dados)).toList();
    clientes.sort((a,b) {
      final nome = a.nomeAbreviado.toLowerCase().compareTo(b.nomeAbreviado.toLowerCase());
      return nome == 0 ? a.id.compareTo(b.id) : nome;
    });
    return clientes;
  }

  ModeloCliente? obter(String id) {
    if (bloqueado) return null;
    final registro = _baseLocal.obter(_entidade, id);
    return registro == null ? null : ModeloCliente.fromJson(registro.dados);
  }

  Future<T> _comAcesso<T>(Future<T> Function() acao) async {
    _autorizar();
    try { final valor = await acao(); _autorizar(); return valor; }
    on FalhaClienteRemoto catch (e) {
      if ((e.status == 401 || e.status == 403) && (sessaoValida?.call() ?? true)) await _revogar();
      rethrow;
    }
  }

  Future<List<ModeloCliente>> carregarRemoto() => _comAcesso(() async {
    final remoto = _remoto;
    if (remoto is FonteDeltaClientes) {
      final cursor = _baseLocal.cursor;
      final lote = await (remoto as FonteDeltaClientes).delta(cursor);
      await _baseLocal.transacionar(() {
        _autorizar();
        if (_baseLocal.cursor != cursor) throw StateError('O cursor mudou durante a consulta.');
        _aplicarDelta(lote);
      });
    } else {
      final clientes = await remoto.listar();
      await _baseLocal.transacionar(() {
        _autorizar();
        for (final c in clientes) {
          if (_operacoes(c.id).isEmpty) _persistir(c);
        }
      });
    }
    return listar();
  });

  List<OperacaoLocal> _operacoes(String id) => _fila.pendentes
    .where((op) => op.entidade == _entidade && op.registroId == id).toList();

  Future<ModeloCliente> salvar(ModeloCliente cliente) => _baseLocal.transacionar(() {
    _autorizar();
    final criacao = cliente.id.isEmpty;
    final id = criacao ? _geradorIdentificador.gerar() : cliente.id;
    final anterior = obter(id);
    final bloqueio = anterior?.estadoLocal;
    final requerResolucao = bloqueio == EstadoLocalCliente.conflito || bloqueio == EstadoLocalCliente.rejeitado;
    final pendente = cliente.copiar(id: id,
      versao: anterior != null && anterior.versao > cliente.versao ? anterior.versao : cliente.versao,
      estadoLocal: requerResolucao ? bloqueio : EstadoLocalCliente.pendente,
      motivo: requerResolucao ? anterior?.motivo : null);
    final operacoes = _operacoes(id);
    final ultima = operacoes.lastOrNull;
    final dados = pendente.paraJson();
    final antes = anterior?.paraJson();
    final campos = <String>{
      for (final campo in ['nomeAbreviado', 'razaoSocial', 'codigoErpPadrao', 'situacaoPadraoId'])
        if (antes == null || antes[campo] != dados[campo]) campo,
    };
    if (!criacao && campos.isEmpty) return anterior!;
    if (ultima != null && ultima.estado == EstadoOperacao.pronta && !ultima.dados.containsKey('grupoFilho')) {
      campos.addAll((ultima.dados['camposAlterados'] as List? ?? const []).cast<String>());
      _fila.substituir(ultima.atualizar(novosDados: {...dados, 'camposAlterados': campos.toList()}));
    } else {
      _fila.adicionar(OperacaoLocal(id: _geradorIdentificador.gerar(), entidade: _entidade, registroId: id,
        tipo: criacao ? TipoOperacaoLocal.criar : TipoOperacaoLocal.alterar,
        versaoBase: cliente.versao, dados: {...dados, 'camposAlterados': campos.toList()}, dependeDe: ultima?.id));
    }
    _persistir(pendente);
    return pendente;
  });

  Future<void> adicionar(String id, String grupo, Map<String,Object?> dados) =>
    _filho(id, grupo, 'adicionar', null, dados);
  Future<void> corrigir(String id, String grupo, String filho, Map<String,Object?> dados) =>
    _filho(id, grupo, 'corrigir', filho, dados);
  Future<void> substituir(String id, String grupo, String filho, Map<String,Object?> dados) =>
    _filho(id, grupo, 'substituir', filho, dados);
  Future<void> preferir(String id, String grupo, String filho, String tipo, {DateTime? momento}) =>
    _filho(id, grupo, 'preferir', filho, {'tipoId':tipo, if (momento != null) 'momento':momento.toUtc().toIso8601String()});

  Future<void> _filho(String id, String grupo, String acao, String? filho, Map<String,Object?> corpo) =>
    _baseLocal.transacionar(() {
      _autorizar();
      final cliente = obter(id);
      if (cliente == null) throw StateError('Salve o Cliente antes de editar os subcadastros.');
      if (!['documentos','enderecos','contatos'].contains(grupo) || (acao == 'preferir' && grupo == 'documentos')) {
        throw ArgumentError.value(grupo);
      }
      final carga = Map<String,Object?>.of(corpo);
      if (acao == 'adicionar' || acao == 'substituir') {
        carga.putIfAbsent('id', _geradorIdentificador.gerar);
        carga.putIfAbsent('inicioEm', () => DateTime.now().toUtc().toIso8601String());
      }
      final operacao = OperacaoLocal(id: _geradorIdentificador.gerar(), entidade: _entidade, registroId: id,
        tipo: TipoOperacaoLocal.alterar, versaoBase: cliente.versao, dependeDe: _operacoes(id).lastOrNull?.id,
        dados: {'grupoFilho': grupo, 'acaoFilho': acao, 'filhoId': filho, 'corpo': carga});
      final projetado = _projetar(cliente, operacao);
      _fila.adicionar(operacao);
      _persistir(projetado.copiar(estadoLocal: EstadoLocalCliente.pendente));
    });

  Future<void> sincronizar() => _envio ??= _comAcesso(_enviarFila).whenComplete(() { _envio = null; });

  Future<void> _enviarFila() async {
    ultimoEnvioConfirmado = false;
    for (final id in _fila.pendentes.where((op) => op.entidade == _entidade).map((op) => op.id).toList()) {
      final op = await _baseLocal.transacionar(() {
        _autorizar();
        final atual = _fila.pendentes.where((x) => x.id == id).firstOrNull;
        if (atual == null || atual.dependeDe != null ||
            atual.estado == EstadoOperacao.conflito || atual.estado == EstadoOperacao.rejeitada) return null;
        final enviada = atual.atualizar(estado: EstadoOperacao.enviada);
        _fila.substituir(enviada);
        return enviada;
      });
      if (op == null) continue;
      try {
        final confirmado = await _remoto.enviar(op);
        if (confirmado.id != op.registroId || confirmado.versao < 1) throw const FormatException('Confirmação inválida.');
        await _baseLocal.transacionar(() {
          _autorizar();
          if (!_fila.pendentes.any((x) => x.id == id)) return;
          _fila.confirmar(id);
          ultimoEnvioConfirmado = true;
          for (final proxima in _operacoes(op.registroId).where((x) => x.dependeDe == id)) {
            _fila.substituir(proxima.atualizar(versao: confirmado.versao, liberar: true));
          }
          final restantes = _operacoes(op.registroId);
          final exibido = restantes.fold(confirmado, _projetar);
          _persistir(exibido.copiar(estadoLocal: restantes.isEmpty ? EstadoLocalCliente.confirmado : EstadoLocalCliente.pendente, motivo: null));
        });
      } on ConflitoClienteRemoto catch (e) {
        if (e.codigo == 'operacao_em_andamento') rethrow;
        await _marcar(op, EstadoOperacao.conflito, e.mensagem);
      } on FalhaClienteRemoto catch (e) {
        if (e.status != 422) rethrow;
        await _marcar(op, EstadoOperacao.rejeitada, e.mensagem);
      }
    }
  }

  ModeloCliente _projetar(ModeloCliente cliente, OperacaoLocal operacao) {
    final grupo = operacao.dados['grupoFilho'] as String?;
    if (grupo == null) {
      final campos = operacao.dados['camposAlterados'] as List? ??
        ['nomeAbreviado', 'razaoSocial', 'codigoErpPadrao', 'situacaoPadraoId'];
      return ModeloCliente.fromJson({...cliente.paraJson(),
        for (final campo in campos.cast<String>()) campo: operacao.dados[campo]});
    }
    final acao = operacao.dados['acaoFilho'];
    final id = operacao.dados['filhoId'];
    final carga = Map<String,Object?>.from(operacao.dados['corpo'] as Map);
    final itens = cliente.filhos(grupo).map((x) => Map<String,Object?>.of(x)).toList();
    final indice = itens.indexWhere((x) => x['id'] == id);
    switch (acao) {
      case 'adicionar':
        if (!itens.any((x) => x['id'] == carga['id'])) itens.add(carga);
      case 'corrigir':
        if (indice >= 0) itens[indice].addAll(carga);
      case 'substituir':
        final anterior = indice < 0 ? <String,Object?>{} : Map<String,Object?>.of(itens[indice]);
        if (indice >= 0) itens[indice]['fimEm'] = carga['inicioEm'];
        if (!itens.any((x) => x['id'] == carga['id'])) itens.add({...anterior, 'fimEm': null, ...carga});
      case 'preferir':
        final vigente = DateTime.tryParse(carga['momento'] as String? ?? '');
        if (vigente != null && vigente.isAfter(DateTime.now())) break;
        final contatos = grupo == 'contatos';
        final campo = contatos ? 'finalidades' : 'tipos';
        for (final item in itens) {
          final vinculos = item[campo] as List? ?? [];
          item[campo] = vinculos.map((v) {
            final tipo = Map<String,Object?>.from(v as Map);
            if (tipo[contatos ? 'tipoContatoId' : 'tipoId'] == carga['tipoId']) {
              tipo[contatos ? 'principal' : 'padrao'] = item['id'] == id;
            }
            return tipo;
          }).toList();
        }
    }
    return ModeloCliente.fromJson({...cliente.paraJson(), grupo: itens});
  }

  Future<void> _marcar(OperacaoLocal op, EstadoOperacao estado, String motivo) =>
    _baseLocal.transacionar(() {
      _autorizar();
      if (!_fila.pendentes.any((x) => x.id == op.id)) return;
      _fila.substituir(op.atualizar(estado: estado, motivo: motivo));
      final cliente = obter(op.registroId);
      if (cliente != null) _persistir(cliente.copiar(motivo: motivo, estadoLocal:
        estado == EstadoOperacao.conflito ? EstadoLocalCliente.conflito : EstadoLocalCliente.rejeitado));
    });

  Future<void> resolver(String id, {required bool manterLocal}) => _comAcesso(() async {
    final remoto = _remoto;
    if (remoto is! FonteDeltaClientes) throw StateError('A fonte não permite consultar a versão atual.');
    final atual = await (remoto as FonteDeltaClientes).consultar(id);
    await _baseLocal.transacionar(() {
      _autorizar();
      final ops = _operacoes(id);
      if (ops.isEmpty || ![EstadoOperacao.conflito, EstadoOperacao.rejeitada].contains(ops.first.estado)) {
        throw StateError('Não há conflito ou rejeição para resolver.');
      }
      final local = obter(id)!;
      for (final op in ops) { _fila.confirmar(op.id); }
      _persistir(atual);
      if (manterLocal) {
        String? anterior;
        for (final op in ops) {
          final chave = _geradorIdentificador.gerar();
          _fila.adicionar(OperacaoLocal(id: chave, entidade: _entidade, registroId: id, tipo: TipoOperacaoLocal.alterar,
            versaoBase: atual.versao, dados: op.dados, dependeDe: anterior));
          anterior = chave;
        }
        _persistir(local.copiar(versao: atual.versao, estadoLocal: EstadoLocalCliente.pendente, motivo: null));
      }
    });
  });

  Future<void> aplicarDelta(LoteDeltaLocal lote) =>
    _baseLocal.transacionar(() => _aplicarDelta(lote));

  void _aplicarDelta(LoteDeltaLocal lote) {
    _autorizar();
    final sincronizador = SincronizadorLocal(_baseLocal);
    final ids = <String>{};
    for (final a in lote.alteracoes) {
      if (a.entidade != _entidade || !ids.add(a.registroId) || a.versao < 1 || a.registroId.isEmpty) {
        throw const FormatException('Alteração de Cliente inválida.');
      }
      if (!a.excluido) {
        final lido = ModeloCliente.fromJson(a.dados);
        if (lido.id != a.registroId || lido.versao != a.versao) throw const FormatException('Registro incompatível.');
      }
    }
    if (lote.cursor < _baseLocal.cursor || (lote.cursor == _baseLocal.cursor && ids.isNotEmpty)) {
      throw StateError('Lote de Clientes atrasado.');
    }
    final aplicaveis = lote.alteracoes.where((a) => a.excluido || _operacoes(a.registroId).isEmpty).toList();
    sincronizador.aplicar(LoteDeltaLocal(cursor: lote.cursor, alteracoes: aplicaveis));
    for (final a in aplicaveis.where((x) => x.excluido)) {
      for (final op in _operacoes(a.registroId)) { _fila.confirmar(op.id); }
    }
  }

  void _persistir(ModeloCliente cliente) {
    _baseLocal.salvar(RegistroLocal(entidade: _entidade, id: cliente.id, versao: cliente.versao, dados: cliente.paraJson()));
  }
}
