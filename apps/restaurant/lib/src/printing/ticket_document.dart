/// A printer-independent description of a ticket.
///
/// Layouts (see `ticket.dart`) build a [TicketDocument]. Encoders turn it
/// into bytes: ESC/POS text mode for Latin-only tickets, or a raster image
/// when the ticket contains Arabic (cheap thermal printers have no Arabic
/// shaping, so text mode would print garbage).
library;

/// Paper roll width. Thermal printers print 8 dots per mm at 203 dpi.
enum PaperWidth {
  mm58(chars: 32, dots: 384),
  mm80(chars: 48, dots: 576);

  const PaperWidth({required this.chars, required this.dots});

  /// Characters per line in the printer's normal (12 x 24 dot) font.
  final int chars;

  /// Printable width in dots.
  final int dots;

  static PaperWidth fromName(String? name) =>
      PaperWidth.values.firstWhere((w) => w.name == name, orElse: () => PaperWidth.mm80);
}

/// Horizontal alignment. `start` is left in LTR and right in RTL.
enum TicketAlign { start, center, end }

/// Character magnification.
enum TicketTextSize {
  normal(width: 1, height: 1),
  tall(width: 1, height: 2),
  large(width: 2, height: 2),
  huge(width: 3, height: 3);

  const TicketTextSize({required this.width, required this.height});

  /// ESC/POS width multiplier (1..8).
  final int width;

  /// ESC/POS height multiplier (1..8).
  final int height;
}

/// One block of a ticket.
sealed class TicketBlock {
  const TicketBlock();

  /// Text content, for search, tests and Arabic detection.
  String get plainText;
}

/// A paragraph. Wrapped to the paper width by the encoder.
final class TicketText extends TicketBlock {
  const TicketText(
    this.text, {
    this.align = TicketAlign.start,
    this.bold = false,
    this.size = TicketTextSize.normal,
    this.highlight = false,
  });

  final String text;
  final TicketAlign align;
  final bool bold;
  final TicketTextSize size;

  /// Printed white on black so the kitchen cannot miss it (notes, allergies).
  final bool highlight;

  @override
  String get plainText => text;
}

/// Two columns: [left] at the start edge, [right] at the end edge.
final class TicketRow extends TicketBlock {
  const TicketRow(this.left, this.right, {this.bold = false, this.size = TicketTextSize.normal});

  final String left;
  final String right;
  final bool bold;
  final TicketTextSize size;

  @override
  String get plainText => '$left $right';
}

/// A horizontal rule.
final class TicketDivider extends TicketBlock {
  const TicketDivider({this.heavy = false});

  final bool heavy;

  @override
  String get plainText => '';
}

/// Blank space, in text lines.
final class TicketFeed extends TicketBlock {
  const TicketFeed([this.lines = 1]);

  final int lines;

  @override
  String get plainText => '';
}

/// A full ticket, ready to encode.
final class TicketDocument {
  const TicketDocument(this.blocks);

  final List<TicketBlock> blocks;

  /// All text, one block per line.
  String get plainText => blocks.map((b) => b.plainText).where((t) => t.isNotEmpty).join('\n');

  /// True when any text needs Arabic shaping, so the ticket must be rasterised.
  bool get needsRaster => containsArabic(plainText);

  /// Arabic tickets read right to left.
  bool get isRtl => needsRaster;
}

final RegExp _arabic = RegExp(
  '[؀-ۿݐ-ݿࢠ-ࣿﭐ-﷿ﹰ-﻿]',
);

/// Whether [text] contains any Arabic-script character.
bool containsArabic(String text) => _arabic.hasMatch(text);
