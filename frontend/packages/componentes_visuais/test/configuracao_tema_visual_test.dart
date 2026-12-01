import 'package:componentes_visuais/componentes_visuais.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('converte resposta publicada da API em tokens visuais', () {
    final configuracao = ConfiguracaoTemaVisual.fromJson(const {
      'codigo': 'portal-principal',
      'versao': 3,
      'tokens': {
        'primaria': '#1769AA',
        'superficie': '#FFFFFF',
        'textoPrimario': '#172033',
        'acaoPerigosa': '#B3261E',
        'raioPequeno': 6,
        'raioMedio': 14,
        'espacamentoPequeno': 8,
        'espacamentoMedio': 16,
        'elevacaoCartao': 1,
      },
    });

    expect(configuracao.codigo, 'portal-principal');
    expect(configuracao.versao, 3);
    expect(configuracao.tokens.primaria, const Color(0xFF1769AA));
    expect(configuracao.tokens.raioMedio, 14);
  });
}
