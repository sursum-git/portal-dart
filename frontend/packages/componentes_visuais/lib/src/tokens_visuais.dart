import 'package:material_ui/material_ui.dart';

@immutable
class TokensVisuais extends ThemeExtension<TokensVisuais> {
  const TokensVisuais({
    required this.primaria,
    required this.superficie,
    required this.textoPrimario,
    required this.acaoPerigosa,
    required this.raioPequeno,
    required this.raioMedio,
    this.espacamentoPequeno = 8,
    this.espacamentoMedio = 16,
    this.elevacaoCartao = 1,
    this.familiaTipografica,
  });

  final Color primaria;
  final Color superficie;
  final Color textoPrimario;
  final Color acaoPerigosa;
  final double raioPequeno;
  final double raioMedio;
  final double espacamentoPequeno;
  final double espacamentoMedio;
  final double elevacaoCartao;
  final String? familiaTipografica;

  @override
  TokensVisuais copyWith({
    Color? primaria,
    Color? superficie,
    Color? textoPrimario,
    Color? acaoPerigosa,
    double? raioPequeno,
    double? raioMedio,
    double? espacamentoPequeno,
    double? espacamentoMedio,
    double? elevacaoCartao,
    String? familiaTipografica,
  }) {
    return TokensVisuais(
      primaria: primaria ?? this.primaria,
      superficie: superficie ?? this.superficie,
      textoPrimario: textoPrimario ?? this.textoPrimario,
      acaoPerigosa: acaoPerigosa ?? this.acaoPerigosa,
      raioPequeno: raioPequeno ?? this.raioPequeno,
      raioMedio: raioMedio ?? this.raioMedio,
      espacamentoPequeno: espacamentoPequeno ?? this.espacamentoPequeno,
      espacamentoMedio: espacamentoMedio ?? this.espacamentoMedio,
      elevacaoCartao: elevacaoCartao ?? this.elevacaoCartao,
      familiaTipografica: familiaTipografica ?? this.familiaTipografica,
    );
  }

  @override
  TokensVisuais lerp(covariant TokensVisuais? other, double t) {
    if (other == null) {
      return this;
    }
    double valor(double inicio, double fim) => inicio + (fim - inicio) * t;

    return TokensVisuais(
      primaria: Color.lerp(primaria, other.primaria, t) ?? primaria,
      superficie: Color.lerp(superficie, other.superficie, t) ?? superficie,
      textoPrimario: Color.lerp(textoPrimario, other.textoPrimario, t) ?? textoPrimario,
      acaoPerigosa: Color.lerp(acaoPerigosa, other.acaoPerigosa, t) ?? acaoPerigosa,
      raioPequeno: valor(raioPequeno, other.raioPequeno),
      raioMedio: valor(raioMedio, other.raioMedio),
      espacamentoPequeno: valor(espacamentoPequeno, other.espacamentoPequeno),
      espacamentoMedio: valor(espacamentoMedio, other.espacamentoMedio),
      elevacaoCartao: valor(elevacaoCartao, other.elevacaoCartao),
      familiaTipografica: t < 0.5 ? familiaTipografica : other.familiaTipografica,
    );
  }
}

extension TokensVisuaisContexto on BuildContext {
  TokensVisuais get tokensVisuais =>
      Theme.of(this).extension<TokensVisuais>() ??
      const TokensVisuais(
        primaria: Color(0xFF0057B8),
        superficie: Color(0xFFFFFFFF),
        textoPrimario: Color(0xFF172033),
        acaoPerigosa: Color(0xFFB3261E),
        raioPequeno: 6,
        raioMedio: 14,
      );
}
