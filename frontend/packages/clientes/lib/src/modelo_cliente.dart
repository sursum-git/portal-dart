enum SituacaoIntegracaoCliente { sincronizado, pendente, conflito }

final class ModeloCliente {
  const ModeloCliente({
    required this.id,
    required this.nomeAbreviado,
    required this.razaoSocial,
    required this.codigoErpPadrao,
    required this.situacaoPadraoId,
    required this.versao,
    required this.situacaoIntegracao,
  });

  factory ModeloCliente.fromJson(Map<String, Object?> json) {
    return ModeloCliente(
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

  static const _ausente = Object();

  final String id;
  final String nomeAbreviado;
  final String razaoSocial;
  final String? codigoErpPadrao;
  final String situacaoPadraoId;
  final int versao;
  final SituacaoIntegracaoCliente situacaoIntegracao;

  ModeloCliente copiar({
    String? id,
    String? nomeAbreviado,
    String? razaoSocial,
    Object? codigoErpPadrao = _ausente,
    String? situacaoPadraoId,
    int? versao,
    SituacaoIntegracaoCliente? situacaoIntegracao,
  }) {
    return ModeloCliente(
      id: id ?? this.id,
      nomeAbreviado: nomeAbreviado ?? this.nomeAbreviado,
      razaoSocial: razaoSocial ?? this.razaoSocial,
      codigoErpPadrao: identical(codigoErpPadrao, _ausente)
          ? this.codigoErpPadrao
          : codigoErpPadrao as String?,
      situacaoPadraoId: situacaoPadraoId ?? this.situacaoPadraoId,
      versao: versao ?? this.versao,
      situacaoIntegracao: situacaoIntegracao ?? this.situacaoIntegracao,
    );
  }

  Map<String, Object?> paraJson() => {
    'id': id,
    'nomeAbreviado': nomeAbreviado,
    'razaoSocial': razaoSocial,
    'codigoErpPadrao': codigoErpPadrao,
    'situacaoPadraoId': situacaoPadraoId,
    'versao': versao,
    'situacaoIntegracao': situacaoIntegracao.name,
  };
}
