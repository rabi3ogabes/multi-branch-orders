import 'dart:math' as math;
import 'dart:ui' as ui;

import 'package:flutter/painting.dart';

import 'escpos.dart';
import 'ticket_document.dart';

/// Draws a ticket with Flutter's text engine, so Arabic is shaped, joined
/// and laid out right to left exactly as on screen, then thresholds it to a
/// 1-bit bitmap for `GS v 0`.
class FlutterTicketRasterizer implements TicketRasterizer {
  const FlutterTicketRasterizer({this.fontFamily, this.threshold = 150});

  /// Optional bundled font. Null uses the platform font (Roboto + Noto
  /// Naskh Arabic on Android, SF + Geeza on iOS).
  final String? fontFamily;

  /// 0..255; lower prints thinner text.
  final int threshold;

  @override
  Future<MonoBitmap> rasterize(TicketDocument document, PaperWidth paper) async {
    final width = paper.dots;
    final margin = paper == PaperWidth.mm58 ? 6.0 : 10.0;
    final contentWidth = width - margin * 2;
    final base = paper == PaperWidth.mm58 ? 22.0 : 24.0;
    final rtl = document.isRtl;
    final direction = rtl ? TextDirection.rtl : TextDirection.ltr;
    final startAlign = rtl ? TextAlign.right : TextAlign.left;
    final endAlign = rtl ? TextAlign.left : TextAlign.right;

    final ops = <_PaintOp>[];
    final painters = <TextPainter>[];
    var y = margin;

    TextPainter painter(String text, TicketTextSize size, bool bold, TextAlign align, double w) {
      final p = TextPainter(
        text: TextSpan(
          text: text,
          style: TextStyle(
            color: const ui.Color(0xFF000000),
            fontSize: base * _scale(size),
            fontWeight: bold ? FontWeight.w700 : FontWeight.w500,
            fontFamily: fontFamily,
            height: 1.25,
          ),
        ),
        textDirection: containsArabic(text) ? TextDirection.rtl : direction,
        textAlign: align,
      )..layout(minWidth: w, maxWidth: w);
      painters.add(p);
      return p;
    }

    for (final item in document.blocks) {
      switch (item) {
        case final TicketText block:
          final p = painter(
            block.text,
            block.size,
            block.bold,
            _textAlign(block.align, rtl: rtl),
            block.highlight ? contentWidth - 8 : contentWidth,
          );
          if (block.highlight) {
            ops.add(_PaintOp.box(ui.Rect.fromLTWH(margin, y, contentWidth, p.height + 6)));
            ops.add(_PaintOp.text(p, ui.Offset(margin + 4, y + 3), white: true));
            y += p.height + 10;
          } else {
            ops.add(_PaintOp.text(p, ui.Offset(margin, y)));
            y += p.height + 2;
          }
        case final TicketRow block:
          // The amount column takes what it needs; the label wraps in the rest.
          final right = painter(block.right, block.size, block.bold, endAlign, contentWidth);
          final rightWidth = block.right.isEmpty ? 0.0 : right.maxIntrinsicWidth.ceilToDouble();
          final leftWidth = math.min(contentWidth, math.max(40.0, contentWidth - rightWidth - 12));
          final left = painter(block.left, block.size, block.bold, startAlign, leftWidth);
          ops
            ..add(_PaintOp.text(left, ui.Offset(rtl ? width - margin - leftWidth : margin, y)))
            ..add(_PaintOp.text(right, ui.Offset(margin, y)));
          y += (left.height > right.height ? left.height : right.height) + 2;
        case final TicketDivider block:
          final thickness = block.heavy ? 4.0 : 2.0;
          final rule = ui.Rect.fromLTWH(margin, y + 6, contentWidth, thickness);
          ops.add(_PaintOp.box(rule, dashed: !block.heavy));
          y += 12 + thickness;
        case final TicketFeed block:
          y += base * 0.8 * block.lines;
      }
    }

    final height = (y + margin).ceil();
    final recorder = ui.PictureRecorder();
    final canvas = ui.Canvas(recorder);
    canvas.drawRect(
      ui.Rect.fromLTWH(0, 0, width.toDouble(), height.toDouble()),
      ui.Paint()..color = const ui.Color(0xFFFFFFFF),
    );
    final black = ui.Paint()..color = const ui.Color(0xFF000000);
    for (final op in ops) {
      op.paint(canvas, black);
    }
    final picture = recorder.endRecording();
    final image = await picture.toImage(width, height);
    try {
      final data = await image.toByteData(format: ui.ImageByteFormat.rawRgba);
      if (data == null) throw StateError('Could not read the ticket image');
      return MonoBitmap.fromRgba(width, height, data.buffer.asUint8List(), threshold: threshold);
    } finally {
      image.dispose();
      picture.dispose();
      for (final p in painters) {
        p.dispose();
      }
    }
  }

  static double _scale(TicketTextSize size) => switch (size) {
    TicketTextSize.normal => 1,
    TicketTextSize.tall => 1.3,
    TicketTextSize.large => 1.6,
    TicketTextSize.huge => 2.6,
  };

  static TextAlign _textAlign(TicketAlign align, {required bool rtl}) => switch (align) {
    TicketAlign.start => rtl ? TextAlign.right : TextAlign.left,
    TicketAlign.center => TextAlign.center,
    TicketAlign.end => rtl ? TextAlign.left : TextAlign.right,
  };
}

/// One deferred drawing step (layout first, paint once the height is known).
class _PaintOp {
  _PaintOp.text(TextPainter this.painter, this.offset, {this.white = false})
    : rect = null,
      dashed = false;

  _PaintOp.box(ui.Rect this.rect, {this.dashed = false})
    : painter = null,
      offset = ui.Offset.zero,
      white = false;

  final TextPainter? painter;
  final ui.Offset offset;
  final bool white;
  final ui.Rect? rect;
  final bool dashed;

  void paint(ui.Canvas canvas, ui.Paint black) {
    final p = painter;
    if (p != null) {
      if (white) {
        // Highlighted text: draw it in white on the black box painted before.
        canvas.saveLayer(null, ui.Paint());
        p.paint(canvas, offset);
        canvas.drawRect(
          ui.Rect.fromLTWH(offset.dx, offset.dy, p.width, p.height),
          ui.Paint()
            ..color = const ui.Color(0xFFFFFFFF)
            ..blendMode = ui.BlendMode.srcIn,
        );
        canvas.restore();
      } else {
        p.paint(canvas, offset);
      }
      return;
    }
    final r = rect!;
    if (!dashed) {
      canvas.drawRect(r, black);
      return;
    }
    const dash = 8.0;
    for (var x = r.left; x < r.right; x += dash * 2) {
      final end = (x + dash) > r.right ? r.right : x + dash;
      canvas.drawRect(ui.Rect.fromLTRB(x, r.top, end, r.bottom), black);
    }
  }
}
