import 'package:componentes_visuais/componentes_visuais.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('tema padrão fornece tokens semânticos essenciais', () {
    final tokens = TemaVisual.padrao();

    expect(tokens.primaria, isNotNull);
    expect(tokens.superficie, isNotNull);
    expect(tokens.textoPrimario, isNotNull);
    expect(tokens.acaoPerigosa, isNotNull);
    expect(tokens.raioPequeno, greaterThan(0));
    expect(tokens.raioMedio, greaterThan(tokens.raioPequeno));
  });

  test('tema criado aplica cor primária e raios dos tokens', () {
    const tokens = TokensVisuais(
      primaria: Color(0xFF0057B8),
      superficie: Color(0xFFFFFFFF),
      textoPrimario: Color(0xFF172033),
      acaoPerigosa: Color(0xFFB3261E),
      raioPequeno: 6,
      raioMedio: 14,
    );

    final tema = TemaVisual.criar(tokens);

    expect(tema.colorScheme.primary, tokens.primaria);
    expect((tema.cardTheme.shape as RoundedRectangleBorder).borderRadius, BorderRadius.circular(tokens.raioMedio));
  });
}
