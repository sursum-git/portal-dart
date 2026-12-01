import 'package:flutter/material.dart';

@immutable
class TokensVisuais {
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
}
