import 'package:material_ui/material_ui.dart';

import 'tokens_visuais.dart';

abstract final class TemaVisual {
  static TokensVisuais padrao() {
    return const TokensVisuais(
      primaria: Color(0xFF0057B8),
      superficie: Color(0xFFFFFFFF),
      textoPrimario: Color(0xFF172033),
      acaoPerigosa: Color(0xFFB3261E),
      raioPequeno: 6,
      raioMedio: 14,
    );
  }

  static ThemeData criar(TokensVisuais tokens) {
    final esquema = ColorScheme.light(
      primary: tokens.primaria,
      surface: tokens.superficie,
      onSurface: tokens.textoPrimario,
      error: tokens.acaoPerigosa,
    );
    final bordaCartao = RoundedRectangleBorder(
      borderRadius: BorderRadius.circular(tokens.raioMedio),
    );

    return ThemeData(
      useMaterial3: true,
      colorScheme: esquema,
      extensions: <ThemeExtension<dynamic>>[tokens],
      fontFamily: tokens.familiaTipografica,
      cardTheme: CardThemeData(
        elevation: tokens.elevacaoCartao,
        shape: bordaCartao,
        color: tokens.superficie,
      ),
      inputDecorationTheme: InputDecorationTheme(
        border: OutlineInputBorder(
          borderRadius: BorderRadius.circular(tokens.raioPequeno),
        ),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(tokens.raioPequeno),
          ),
        ),
      ),
    );
  }
}
