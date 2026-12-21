import 'package:flutter/material.dart';

import '../tokens/app_colors.dart';

/// The Sufra symbol: a stepped Sadu diamond (two woven rings) around a gold
/// dish, drawn in code so it is crisp at any size and takes any colours
/// (event themes recolour it). Same geometry as `brand/logo/sufra-symbol.svg`.
class SufraMark extends StatelessWidget {
  const SufraMark({
    super.key,
    this.size = 32,
    this.plate = AppPalette.maroon,
    this.rim = AppPalette.gold,
    this.semanticLabel = 'Sufra',
  });

  final double size;

  /// The two woven rings.
  final Color plate;

  /// The dish at the heart.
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

/// The mark's two shapes on its 256 grid, for painters that animate it
/// (the pull-to-refresh draws the rings in and turns them).
abstract final class SufraMarkShapes {
  /// The side of the square grid both paths are drawn on.
  static const double grid = 256;

  /// The two woven rings (even-odd filled).
  static Path get rings => _SufraMarkPainter._rings;

  /// The gold dish at the heart.
  static Path get dish => _SufraMarkPainter._dish;
}

class _SufraMarkPainter extends CustomPainter {
  const _SufraMarkPainter({required this.plate, required this.rim});

  final Color plate;
  final Color rim;

  // Drawn on a 256 grid, like the SVG master (brand/logo).
  static const List<List<double>> _outer = [
    [161.68, 53.89, 175.16, 53.89, 175.16, 67.37, 188.63, 67.37, 188.63, 80.84, 202.11, 80.84, 202.11, 94.32, 215.58, 94.32, 215.58, 107.79, 229.05, 107.79, 229.05, 121.26, 242.53, 121.26, 242.53, 134.74, 229.05, 134.74, 229.05, 148.21, 215.58, 148.21, 215.58, 161.68, 202.11, 161.68, 202.11, 175.16, 188.63, 175.16, 188.63, 188.63, 175.16, 188.63, 175.16, 202.11, 161.68, 202.11, 161.68, 215.58, 148.21, 215.58, 148.21, 229.05, 134.74, 229.05, 134.74, 242.53, 121.26, 242.53, 121.26, 229.05, 107.79, 229.05, 107.79, 215.58, 94.32, 215.58, 94.32, 202.11, 80.84, 202.11, 80.84, 188.63, 67.37, 188.63, 67.37, 175.16, 53.89, 175.16, 53.89, 161.68, 40.42, 161.68, 40.42, 148.21, 26.95, 148.21, 26.95, 134.74, 13.47, 134.74, 13.47, 121.26, 26.95, 121.26, 26.95, 107.79, 40.42, 107.79, 40.42, 94.32, 53.89, 94.32, 53.89, 80.84, 67.37, 80.84, 67.37, 67.37, 80.84, 67.37, 80.84, 53.89, 94.32, 53.89, 94.32, 40.42, 107.79, 40.42, 107.79, 26.95, 121.26, 26.95, 121.26, 13.47, 134.74, 13.47, 134.74, 26.95, 148.21, 26.95, 148.21, 40.42, 161.68, 40.42],
    [161.68, 175.16, 175.16, 175.16, 175.16, 161.68, 188.63, 161.68, 188.63, 148.21, 202.11, 148.21, 202.11, 134.74, 215.58, 134.74, 215.58, 121.26, 202.11, 121.26, 202.11, 107.79, 188.63, 107.79, 188.63, 94.32, 175.16, 94.32, 175.16, 80.84, 161.68, 80.84, 161.68, 67.37, 148.21, 67.37, 148.21, 53.89, 134.74, 53.89, 134.74, 40.42, 121.26, 40.42, 121.26, 53.89, 107.79, 53.89, 107.79, 67.37, 94.32, 67.37, 94.32, 80.84, 80.84, 80.84, 80.84, 94.32, 67.37, 94.32, 67.37, 107.79, 53.89, 107.79, 53.89, 121.26, 40.42, 121.26, 40.42, 134.74, 53.89, 134.74, 53.89, 148.21, 67.37, 148.21, 67.37, 161.68, 80.84, 161.68, 80.84, 175.16, 94.32, 175.16, 94.32, 188.63, 107.79, 188.63, 107.79, 202.11, 121.26, 202.11, 121.26, 215.58, 134.74, 215.58, 134.74, 202.11, 148.21, 202.11, 148.21, 188.63, 161.68, 188.63],
  ];
  static const List<List<double>> _inner = [
    [175.16, 121.26, 188.63, 121.26, 188.63, 134.74, 175.16, 134.74, 175.16, 148.21, 161.68, 148.21, 161.68, 161.68, 148.21, 161.68, 148.21, 175.16, 134.74, 175.16, 134.74, 188.63, 121.26, 188.63, 121.26, 175.16, 107.79, 175.16, 107.79, 161.68, 94.32, 161.68, 94.32, 148.21, 80.84, 148.21, 80.84, 134.74, 67.37, 134.74, 67.37, 121.26, 80.84, 121.26, 80.84, 107.79, 94.32, 107.79, 94.32, 94.32, 107.79, 94.32, 107.79, 80.84, 121.26, 80.84, 121.26, 67.37, 134.74, 67.37, 134.74, 80.84, 148.21, 80.84, 148.21, 94.32, 161.68, 94.32, 161.68, 107.79, 175.16, 107.79],
    [94.32, 121.26, 94.32, 134.74, 107.79, 134.74, 107.79, 148.21, 121.26, 148.21, 121.26, 161.68, 134.74, 161.68, 134.74, 148.21, 148.21, 148.21, 148.21, 134.74, 161.68, 134.74, 161.68, 121.26, 148.21, 121.26, 148.21, 107.79, 134.74, 107.79, 134.74, 94.32, 121.26, 94.32, 121.26, 107.79, 107.79, 107.79, 107.79, 121.26],
  ];
  static const List<List<double>> _heart = [
    [128, 100.38, 155.62, 128, 128, 155.62, 100.38, 128],
  ];

  static Path _path(List<List<double>> loops) {
    final path = Path()..fillType = PathFillType.evenOdd;
    for (final loop in loops) {
      path.moveTo(loop[0], loop[1]);
      for (var i = 2; i < loop.length; i += 2) {
        path.lineTo(loop[i], loop[i + 1]);
      }
      path.close();
    }
    return path;
  }

  static final Path _rings = _path([..._outer, ..._inner]);

  static final Path _dish = _path(_heart);

  @override
  void paint(Canvas canvas, Size size) {
    final scale = size.shortestSide / 256;
    canvas
      ..save()
      ..scale(scale)
      ..drawPath(_rings, Paint()..color = plate..isAntiAlias = true)
      ..drawPath(_dish, Paint()..color = rim..isAntiAlias = true)
      ..restore();
  }

  @override
  bool shouldRepaint(_SufraMarkPainter old) => old.plate != plate || old.rim != rim;
}
