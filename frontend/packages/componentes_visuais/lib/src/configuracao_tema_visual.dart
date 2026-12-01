import 'package:flutter/material.dart';

import 'tokens_visuais.dart';

@immutable
class ConfiguracaoTemaVisual {
  const ConfiguracaoTemaVisual({
    required this.codigo,
    required this.versao,
    required this.tokens,
  });

  factory ConfiguracaoTemaVisual.fromJson(Map<String, dynamic> json) {
    final tokens = Map<String, dynamic>.from(json['tokens'] as Map);

    return ConfiguracaoTemaVisual(
      codigo: json['codigo'] as String,
      versao: json['versao'] as int,
      tokens: TokensVisuais(
        primaria: _cor(tokens['primaria'] as String),
        superficie: _cor(tokens['superficie'] as String),
        textoPrimario: _cor(tokens['textoPrimario'] as String),
        acaoPerigosa: _cor(tokens['acaoPerigosa'] as String),
        raioPequeno: (tokens['raioPequeno'] as num).toDouble(),
        raioMedio: (tokens['raioMedio'] as num).toDouble(),
        espacamentoPequeno: (tokens['espacamentoPequeno'] as num).toDouble(),
        espacamentoMedio: (tokens['espacamentoMedio'] as num).toDouble(),
        elevacaoCartao: (tokens['elevacaoCartao'] as num).toDouble(),
      ),
    );
  }

  final String codigo;
  final int versao;
  final TokensVisuais tokens;

  static Color _cor(String hexadecimal) {
    return Color(int.parse(hexadecimal.substring(1), radix: 16) | 0xFF000000);
  }
}
