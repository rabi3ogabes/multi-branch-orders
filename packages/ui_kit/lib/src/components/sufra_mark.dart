import 'dart:math' as math;

import 'package:flutter/material.dart';

import '../tokens/app_colors.dart';

/// The Sufra symbol: Qatar's nine-point serration splitting a round plate,
/// drawn in code so it is crisp at any size and takes any colours (event
/// themes recolour it). Same geometry as `brand/logo/sufra-symbol.svg`.
class SufraMark extends StatelessWidget {
  const SufraMark({
    super.key,
    this.size = 32,
    this.plate = AppPalette.maroon,
    this.rim = AppPalette.gold,
    this.semanticLabel = 'Sufra',
  });

  final double size;
  final Color plate;
  final Color rim;
  final String? semanticLabel;

  @override
  Widget build(BuildContext context) {
    final mark = CustomPaint(
      size: Size.square(size),
      painter: _SufraMarkPainter(plate: plate, rim: rim),
    );
    final label = semanticLabel;
    return label == null
        ? ExcludeSemantics(child: mark)
        : Semantics(label: label, image: true, child: mark);
  }
}

class _SufraMarkPainter extends CustomPainter {
  const _SufraMarkPainter({required this.plate, required this.rim});

  final Color plate;
  final Color rim;

  // Drawn on a 256 grid, like the SVG master.
  static const double _c = 128;
  static const double _r = 110;
  static const double _x0 = 102;
  static const double _amp = 26;
  static const int _points = 9;
  static const double _rimGap = 16;
  static const double _rimWidth = 22;

  static final Path _plate = () {
    final half = math.sqrt(_r * _r - math.pow(_x0 - _c, 2));
    final top = _c - half;
    final bottom = _c + half;
    final path = Path()..moveTo(_x0, top);
    for (var i = 1; i < _points * 2; i++) {
      final y = (_c - _r) + 2 * _r * i / (_points * 2);
      if (y <= top || y >= bottom) continue;
      path.lineTo(i.isOdd ? _x0 + _amp : _x0, y);
    }
    path
      ..lineTo(_x0, bottom)
      ..arcToPoint(
        Offset(_x0, top),
        radius: const Radius.circular(_r),
        largeArc: true,
        clockwise: false,
      )
      ..close();
    return path;
  }();

  static final Path _rim = () {
    const x = _x0 - _rimGap;
    const inner = _r - _rimWidth;
    final outerHalf = math.sqrt(_r * _r - math.pow(x - _c, 2));
    final innerHalf = math.sqrt(inner * inner - math.pow(x - _c, 2));
    return Path()
      ..moveTo(x, _c - outerHalf)
      ..arcToPoint(Offset(x, _c + outerHalf), radius: const Radius.circular(_r), clockwise: false)
      ..lineTo(x, _c + innerHalf)
      ..arcToPoint(Offset(x, _c - innerHalf), radius: const Radius.circular(inner))
      ..close();
  }();

  @override
  void paint(Canvas canvas, Size size) {
    final scale = size.shortestSide / 256;
    canvas
      ..save()
      ..scale(scale)
      ..drawPath(_plate, Paint()..color = plate..isAntiAlias = true)
      ..drawPath(_rim, Paint()..color = rim..isAntiAlias = true)
      ..restore();
  }

  @override
  bool shouldRepaint(_SufraMarkPainter old) => old.plate != plate || old.rim != rim;
}
