enum SituacaoIntegracaoCliente { sincronizado, pendente, conflito }

enum EstadoLocalCliente { confirmado, pendente, conflito, rejeitado }

final class ModeloCliente {
  const ModeloCliente({
    required this.id,
    required this.nomeAbreviado,
    required this.razaoSocial,
    required this.codigoErpPadrao,
    required this.situacaoPadraoId,
    required this.versao,
    required SituacaoIntegracaoCliente situacaoIntegracao,
    this.estadoLocal = EstadoLocalCliente.confirmado,
    this.motivo,
    this.unidades = const [], this.documentos = const [], this.enderecos = const [], this.contatos = const [],
  }) : situacaoErp = situacaoIntegracao;

  factory ModeloCliente.fromJson(Map<String, Object?> json) {
    return ModeloCliente(
      unidades: _itens(json['unidades']), documentos: _itens(json['documentos']),
      enderecos: _itens(json['enderecos']), contatos: _itens(json['contatos']),
      estadoLocal: EstadoLocalCliente.values.byName(json['estadoLocal'] as String? ?? 'confirmado'),
      motivo: json['motivoLocal'] as String?,
      id: json['id'] as String? ?? '',
      nomeAbreviado: json['nomeAbreviado'] as String? ?? '',
      razaoSocial: json['razaoSocial'] as String? ?? '',
      codigoErpPadrao: json['codigoErpPadrao'] as String?,
      situacaoPadraoId: json['situacaoPadraoId'] as String? ?? '',
      versao: (json['versao'] as num?)?.toInt() ?? 0,
      situacaoIntegracao: SituacaoIntegracaoCliente.values.firstWhere(
        (valor) => valor.name == json['situacaoIntegracao'],
        orElse: () => SituacaoIntegracaoCliente.sincronizado,
      ),
    );
  }

  static List<Map<String, Object?>> _itens(Object? itens) => (itens as List? ?? const [])
    .map((v) => Map<String, Object?>.unmodifiable(v as Map)).toList(growable: false);

  final EstadoLocalCliente estadoLocal;
  final String? motivo;
  final List<Map<String,Object?>> unidades, documentos, enderecos, contatos;
  List<Map<String,Object?>> filhos(String grupo) => switch (grupo) {
    'documentos' => documentos, 'enderecos' => enderecos, 'contatos' => contatos,
    _ => throw ArgumentError.value(grupo),
  };
  Map<String,Object?>? vinculo(String unidade) =>
    unidades.where((item) => item['unidadeId'] == unidade).firstOrNull;
  String? codigoEfetivo(String unidade) => vinculo(unidade)?['codigoErpExcecao'] as String? ?? codigoErpPadrao;
  String situacaoEfetiva(String unidade) => vinculo(unidade)?['situacaoExcecaoId'] as String? ?? situacaoPadraoId;

  static const _ausente = Object();

  final String id;
  final String nomeAbreviado;
  final String razaoSocial;
  final String? codigoErpPadrao;
  final String situacaoPadraoId;
  final int versao;
  final SituacaoIntegracaoCliente situacaoErp;
  SituacaoIntegracaoCliente get situacaoIntegracao => switch (estadoLocal) {
    EstadoLocalCliente.pendente => SituacaoIntegracaoCliente.pendente,
    EstadoLocalCliente.conflito => SituacaoIntegracaoCliente.conflito,
    _ => situacaoErp,
  };

  ModeloCliente copiar({
    String? id,
    String? nomeAbreviado,
    String? razaoSocial,
    Object? codigoErpPadrao = _ausente,
    String? situacaoPadraoId,
    int? versao,
    SituacaoIntegracaoCliente? situacaoIntegracao,
    EstadoLocalCliente? estadoLocal, Object? motivo = _ausente,
  }) {
    return ModeloCliente(
      id: id ?? this.id,
      estadoLocal: estadoLocal ?? this.estadoLocal, motivo: identical(motivo, _ausente) ? this.motivo : motivo as String?,
      unidades: unidades, documentos: documentos, enderecos: enderecos, contatos: contatos,
      nomeAbreviado: nomeAbreviado ?? this.nomeAbreviado,
      razaoSocial: razaoSocial ?? this.razaoSocial,
      codigoErpPadrao: identical(codigoErpPadrao, _ausente)
          ? this.codigoErpPadrao
          : codigoErpPadrao as String?,
      situacaoPadraoId: situacaoPadraoId ?? this.situacaoPadraoId,
      versao: versao ?? this.versao,
      situacaoIntegracao: situacaoIntegracao ?? situacaoErp,
    );
  }

  Map<String, Object?> paraJson() => {
    'id': id,
    'unidades': unidades, 'documentos': documentos, 'enderecos': enderecos, 'contatos': contatos,
    'estadoLocal': estadoLocal.name, if (motivo != null) 'motivoLocal': motivo,
    'nomeAbreviado': nomeAbreviado,
    'razaoSocial': razaoSocial,
    'codigoErpPadrao': codigoErpPadrao,
    'situacaoPadraoId': situacaoPadraoId,
    'versao': versao,
    'situacaoIntegracao': situacaoErp.name,
  };
}
