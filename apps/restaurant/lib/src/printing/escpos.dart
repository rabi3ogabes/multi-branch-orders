import 'dart:typed_data';

import 'ticket_document.dart';

/// ESC/POS alignment values for `ESC a n`.
enum EscPosAlign { left, center, right }

/// Builds a raw ESC/POS byte stream. Pure Dart, no plugin, so every command
/// is unit tested.
class EscPosBuilder {
  final List<int> _bytes = <int>[];

  /// Code page used for text: WPC1252 (Western European) on Epson-compatible printers.
  static const int codePageWpc1252 = 16;

  Uint8List get bytes => Uint8List.fromList(_bytes);

  int get length => _bytes.length;

  /// Raw bytes, for commands this builder does not wrap.
  void raw(List<int> data) => _bytes.addAll(data);

  /// `ESC @`: reset the printer to its power-on state.
  void init() => _bytes.addAll(const [0x1B, 0x40]);

  /// `ESC t n`: select the character code page.
  void codePage(int n) => _bytes.addAll([0x1B, 0x74, n & 0xFF]);

  /// `ESC a n`.
  void align(EscPosAlign align) => _bytes.addAll([0x1B, 0x61, align.index]);

  /// `ESC E n`.
  void bold(bool on) => _bytes.addAll([0x1B, 0x45, on ? 1 : 0]);

  /// `GS B n`: white text on black.
  void reverse(bool on) => _bytes.addAll([0x1D, 0x42, on ? 1 : 0]);

  /// `GS ! n`: character size, each multiplier 1..8.
  void size({int width = 1, int height = 1}) {
    final w = _clamp(width, 1, 8) - 1;
    final h = _clamp(height, 1, 8) - 1;
    _bytes.addAll([0x1D, 0x21, (w << 4) | h]);
  }

  /// Text without a line break, encoded for [codePageWpc1252].
  void text(String value) => _bytes.addAll(encodeText(value));

  /// Text followed by `LF`.
  void line([String value = '']) {
    text(value);
    _bytes.add(0x0A);
  }

  /// `ESC d n`: print and feed [lines] lines.
  void feed([int lines = 1]) => _bytes.addAll([0x1B, 0x64, _clamp(lines, 0, 255)]);

  /// `GS V 66 0`: feed to the cutter and do a partial cut.
  void cut() => _bytes.addAll(const [0x1D, 0x56, 66, 0]);

  /// `GS v 0`: print a monochrome raster image, in bands of [bandRows] rows
  /// so small printer buffers never overflow.
  void raster(MonoBitmap image, {int bandRows = 128}) {
    final widthBytes = image.bytesPerRow;
    for (var top = 0; top < image.height; top += bandRows) {
      final rows = (image.height - top) < bandRows ? image.height - top : bandRows;
      _bytes.addAll([
        0x1D, 0x76, 0x30, 0x00, //
        widthBytes & 0xFF, (widthBytes >> 8) & 0xFF,
        rows & 0xFF, (rows >> 8) & 0xFF,
      ]);
      final start = top * widthBytes;
      _bytes.addAll(image.data.sublist(start, start + rows * widthBytes));
    }
  }
}

int _clamp(int value, int min, int max) => value < min ? min : (value > max ? max : value);

/// Encodes [value] for code page WPC1252. Characters the code page lacks
/// become `?`, so a ticket never prints control garbage.
Uint8List encodeText(String value) {
  final out = <int>[];
  for (final rune in value.runes) {
    if (rune == 0x0A || (rune >= 0x20 && rune < 0x7F)) {
      out.add(rune);
    } else if (rune >= 0xA0 && rune <= 0xFF) {
      out.add(rune);
    } else {
      out.add(_cp1252Extras[rune] ?? 0x3F);
    }
  }
  return Uint8List.fromList(out);
}

const Map<int, int> _cp1252Extras = {
  0x20AC: 0x80, // €
  0x201A: 0x82,
  0x2026: 0x85, // …
  0x2018: 0x91,
  0x2019: 0x92,
  0x201C: 0x93,
  0x201D: 0x94,
  0x2022: 0x95, // •
  0x2013: 0x96, // –
  0x2014: 0x97, // —
};

/// Word-wraps [text] to [width] columns. Words longer than a line are split.
/// Leading spaces (indentation) are kept on every wrapped line.
List<String> wrapText(String text, int width) {
  if (width < 1) return [text];
  final lines = <String>[];
  for (final paragraph in text.split('\n')) {
    final trimmed = paragraph.trimLeft();
    final indentLength = paragraph.length - trimmed.length;
    final indent = indentLength < width ~/ 2 ? ' ' * indentLength : '';
    final before = lines.length;
    var current = indent;
    var hasWord = false;
    for (final word in trimmed.split(' ')) {
      if (word.isEmpty) continue;
      var rest = word;
      while (rest.isNotEmpty) {
        final sep = hasWord ? ' ' : '';
        if (current.length + sep.length + rest.length <= width) {
          current = '$current$sep$rest';
          hasWord = true;
          rest = '';
        } else if (hasWord) {
          lines.add(current);
          current = indent;
          hasWord = false;
        } else {
          // A word longer than a whole line: hard split it.
          final room = width - current.length;
          lines.add('$current${rest.substring(0, room)}');
          rest = rest.substring(room);
          current = indent;
        }
      }
    }
    if (hasWord) {
      lines.add(current);
    } else if (lines.length == before) {
      lines.add('');
    }
  }
  return lines;
}

/// Two columns in [width]: [left] at the start, [right] flush at the end.
/// A long [left] wraps; [right] stays on the first line.
List<String> twoColumns(String left, String right, int width) {
  if (right.isEmpty) return wrapText(left, width);
  final rightText = right.length >= width ? right.substring(0, width - 1) : right;
  final leftWidth = width - rightText.length - 1;
  final leftLines = leftWidth > 0 ? wrapText(left, leftWidth) : <String>[left];
  final first = leftLines.first;
  final lines = <String>['${first.padRight(width - rightText.length)}$rightText'];
  lines.addAll(leftLines.skip(1));
  return lines;
}

/// A 1-bit image: rows of packed bits, most significant bit first,
/// `1` = black dot. This is the layout `GS v 0` expects.
class MonoBitmap {
  MonoBitmap(this.width, this.height, this.data)
    : assert(data.length == ((width + 7) >> 3) * height, 'data size must match');

  /// From straight or premultiplied RGBA pixels (4 bytes each). A pixel is
  /// black when it is opaque enough and darker than [threshold] (0..255).
  factory MonoBitmap.fromRgba(int width, int height, Uint8List rgba, {int threshold = 160}) {
    final bytesPerRow = (width + 7) >> 3;
    final data = Uint8List(bytesPerRow * height);
    for (var y = 0; y < height; y++) {
      for (var x = 0; x < width; x++) {
        final i = (y * width + x) * 4;
        final a = rgba[i + 3];
        // Composite over white so transparent areas print as paper.
        final r = rgba[i] * a ~/ 255 + (255 - a);
        final g = rgba[i + 1] * a ~/ 255 + (255 - a);
        final b = rgba[i + 2] * a ~/ 255 + (255 - a);
        final luminance = (r * 299 + g * 587 + b * 114) ~/ 1000;
        if (luminance < threshold) {
          data[y * bytesPerRow + (x >> 3)] |= 0x80 >> (x & 7);
        }
      }
    }
    return MonoBitmap(width, height, data);
  }

  /// Builds a bitmap from a pixel test, for tests and simple graphics.
  factory MonoBitmap.generate(int width, int height, bool Function(int x, int y) isBlack) {
    final bytesPerRow = (width + 7) >> 3;
    final data = Uint8List(bytesPerRow * height);
    for (var y = 0; y < height; y++) {
      for (var x = 0; x < width; x++) {
        if (isBlack(x, y)) data[y * bytesPerRow + (x >> 3)] |= 0x80 >> (x & 7);
      }
    }
    return MonoBitmap(width, height, data);
  }

  final int width;
  final int height;
  final Uint8List data;

  int get bytesPerRow => (width + 7) >> 3;

  bool isBlack(int x, int y) => (data[y * bytesPerRow + (x >> 3)] & (0x80 >> (x & 7))) != 0;
}

/// Renders a [TicketDocument] to a bitmap [PaperWidth.dots] wide. The
/// Flutter implementation lives in `raster.dart`; tests use fakes.
abstract interface class TicketRasterizer {
  Future<MonoBitmap> rasterize(TicketDocument document, PaperWidth paper);
}

/// Encodes a [TicketDocument] in ESC/POS text mode (Latin scripts only).
class TextTicketRenderer {
  const TextTicketRenderer(this.paper);

  final PaperWidth paper;

  /// Bytes for the document's body, without init or cut.
  void writeTo(EscPosBuilder out, TicketDocument document) {
    for (final item in document.blocks) {
      switch (item) {
        case final TicketText block:
          _style(out, bold: block.bold, size: block.size, reverse: block.highlight);
          out.align(_align(block.align));
          final cols = paper.chars ~/ block.size.width;
          for (final l in wrapText(block.text, cols)) {
            // Pad highlighted lines so the black band spans the full width.
            out.line(block.highlight && block.align == TicketAlign.start ? l.padRight(cols) : l);
          }
        case final TicketRow block:
          _style(out, bold: block.bold, size: block.size);
          out.align(EscPosAlign.left);
          final rowCols = paper.chars ~/ block.size.width;
          for (final l in twoColumns(block.left, block.right, rowCols)) {
            out.line(l);
          }
        case final TicketDivider block:
          _style(out, bold: block.heavy);
          out
            ..align(EscPosAlign.left)
            ..line((block.heavy ? '=' : '-') * paper.chars);
        case final TicketFeed block:
          _style(out);
          for (var i = 0; i < block.lines; i++) {
            out.line();
          }
      }
    }
    _style(out);
    out.align(EscPosAlign.left);
  }

  static void _style(
    EscPosBuilder out, {
    bool bold = false,
    TicketTextSize size = TicketTextSize.normal,
    bool reverse = false,
  }) {
    out
      ..bold(bold)
      ..size(width: size.width, height: size.height)
      ..reverse(reverse);
  }

  static EscPosAlign _align(TicketAlign align) => switch (align) {
    TicketAlign.start => EscPosAlign.left,
    TicketAlign.center => EscPosAlign.center,
    TicketAlign.end => EscPosAlign.right,
  };
}

/// How a document will be sent to the printer.
enum TicketRenderMode { text, raster }

/// Arabic needs shaping and RTL, which cheap printers cannot do: rasterise.
TicketRenderMode renderModeFor(TicketDocument document, {bool forceRaster = false}) =>
    (forceRaster || document.needsRaster) ? TicketRenderMode.raster : TicketRenderMode.text;

/// Turns documents into one printable byte stream.
class TicketEncoder {
  const TicketEncoder({required this.rasterizer});

  final TicketRasterizer rasterizer;

  /// Encodes [documents] in order, each followed by a cut.
  Future<Uint8List> encode(
    List<TicketDocument> documents,
    PaperWidth paper, {
    bool forceRaster = false,
    int feedBeforeCut = 4,
  }) async {
    final out = EscPosBuilder()..init();
    for (final document in documents) {
      switch (renderModeFor(document, forceRaster: forceRaster)) {
        case TicketRenderMode.text:
          out.codePage(EscPosBuilder.codePageWpc1252);
          TextTicketRenderer(paper).writeTo(out, document);
        case TicketRenderMode.raster:
          out
            ..align(EscPosAlign.left)
            ..raster(await rasterizer.rasterize(document, paper));
      }
      out
        ..feed(feedBeforeCut)
        ..cut();
    }
    return out.bytes;
  }
}
