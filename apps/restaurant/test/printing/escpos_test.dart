import 'dart:typed_data';

import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/printing/escpos.dart';
import 'package:restaurant/src/printing/ticket_document.dart';

import 'fixtures.dart';

void main() {
  group('EscPosBuilder', () {
    test('init is ESC @', () {
      expect((EscPosBuilder()..init()).bytes, [0x1B, 0x40]);
    });

    test('cut is GS V 66 0', () {
      expect((EscPosBuilder()..cut()).bytes, [0x1D, 0x56, 66, 0]);
    });

    test('alignment is ESC a n', () {
      expect((EscPosBuilder()..align(EscPosAlign.left)).bytes, [0x1B, 0x61, 0]);
      expect((EscPosBuilder()..align(EscPosAlign.center)).bytes, [0x1B, 0x61, 1]);
      expect((EscPosBuilder()..align(EscPosAlign.right)).bytes, [0x1B, 0x61, 2]);
    });

    test('bold is ESC E n', () {
      expect((EscPosBuilder()..bold(true)).bytes, [0x1B, 0x45, 1]);
      expect((EscPosBuilder()..bold(false)).bytes, [0x1B, 0x45, 0]);
    });

    test('size packs width and height multipliers into GS ! n', () {
      expect((EscPosBuilder()..size()).bytes, [0x1D, 0x21, 0x00]);
      expect((EscPosBuilder()..size(width: 2, height: 2)).bytes, [0x1D, 0x21, 0x11]);
      expect((EscPosBuilder()..size(height: 2)).bytes, [0x1D, 0x21, 0x01]);
      expect((EscPosBuilder()..size(width: 20, height: 0)).bytes, [0x1D, 0x21, 0x70]);
    });

    test('feed, reverse and code page', () {
      expect((EscPosBuilder()..feed(3)).bytes, [0x1B, 0x64, 3]);
      expect((EscPosBuilder()..reverse(true)).bytes, [0x1D, 0x42, 1]);
      expect((EscPosBuilder()..codePage(16)).bytes, [0x1B, 0x74, 16]);
    });

    test('line ends with LF', () {
      expect((EscPosBuilder()..line('Hi')).bytes, [0x48, 0x69, 0x0A]);
    });

    test('raster writes GS v 0 with width in bytes and height in rows', () {
      final image = MonoBitmap.generate(16, 2, (x, y) => x < 8);
      final bytes = (EscPosBuilder()..raster(image)).bytes;
      expect(bytes, [0x1D, 0x76, 0x30, 0x00, 2, 0, 2, 0, 0xFF, 0x00, 0xFF, 0x00]);
    });

    test('raster splits tall images into bands', () {
      final image = MonoBitmap.generate(8, 300, (x, y) => true);
      final bytes = (EscPosBuilder()..raster(image, bandRows: 128)).bytes;
      // Three bands (128 + 128 + 44 rows), each with an 8-byte header.
      expect(bytes.length, 300 + 3 * 8);
      expect(bytes.sublist(0, 8), [0x1D, 0x76, 0x30, 0, 1, 0, 128, 0]);
      expect(bytes.sublist(8 + 128, 8 + 128 + 8), [0x1D, 0x76, 0x30, 0, 1, 0, 128, 0]);
      expect(bytes.sublist(2 * (8 + 128), 2 * (8 + 128) + 8), [0x1D, 0x76, 0x30, 0, 1, 0, 44, 0]);
    });
  });

  group('encodeText', () {
    test('keeps ASCII and Latin-1, maps the euro sign, replaces the rest', () {
      expect(encodeText('Café €5'), [0x43, 0x61, 0x66, 0xE9, 0x20, 0x80, 0x35]);
      expect(encodeText('ش'), [0x3F]);
    });
  });

  group('MonoBitmap', () {
    test('thresholds RGBA pixels, MSB first', () {
      // 2x1: black, white.
      final rgba = Uint8List.fromList([0, 0, 0, 255, 255, 255, 255, 255]);
      final image = MonoBitmap.fromRgba(2, 1, rgba);
      expect(image.data, [0x80]);
      expect(image.isBlack(0, 0), isTrue);
      expect(image.isBlack(1, 0), isFalse);
    });

    test('transparent pixels print as paper', () {
      final rgba = Uint8List.fromList([0, 0, 0, 0]);
      expect(MonoBitmap.fromRgba(1, 1, rgba).data, [0x00]);
    });
  });

  group('wrapText', () {
    test('wraps on word boundaries', () {
      expect(wrapText('The quick brown fox jumps over the lazy dog', 10), [
        'The quick',
        'brown fox',
        'jumps over',
        'the lazy',
        'dog',
      ]);
    });

    test('hard-splits words longer than a line', () {
      expect(wrapText('ABCDEFGHIJKL', 5), ['ABCDE', 'FGHIJ', 'KL']);
    });

    test('keeps indentation on wrapped lines', () {
      expect(wrapText('    + Extra cheese and onions', 16), [
        '    + Extra',
        '    cheese and',
        '    onions',
      ]);
    });

    test('keeps empty paragraphs', () {
      expect(wrapText('a\n\nb', 32), ['a', '', 'b']);
    });

    for (final paper in PaperWidth.values) {
      test('never exceeds ${paper.chars} columns', () {
        const text =
            'Double smash burger with extra cheddar, caramelised onions, pickles and our '
            'house sauce, no tomato please, cut in half';
        final lines = wrapText(text, paper.chars);
        expect(lines.every((l) => l.length <= paper.chars), isTrue);
        expect(lines.join(' ').replaceAll(RegExp(' +'), ' '), text);
      });
    }
  });

  group('twoColumns', () {
    test('pads to exactly 32 columns', () {
      final lines = twoColumns('Subtotal', 'SAR 62.00', 32);
      expect(lines, hasLength(1));
      expect(lines.first.length, 32);
      expect(lines.first, startsWith('Subtotal'));
      expect(lines.first, endsWith('SAR 62.00'));
    });

    test('pads to exactly 48 columns', () {
      final lines = twoColumns('TOTAL', 'SAR 128.50', 48);
      expect(lines.single.length, 48);
      expect(lines.single, 'TOTAL${' ' * 33}SAR 128.50');
    });

    for (final paper in PaperWidth.values) {
      test('wraps a long label and keeps the amount on line 1 at ${paper.chars}', () {
        const left = '2 × Large pepperoni pizza with extra cheese and jalapenos';
        const right = 'SAR 128.00';
        final lines = twoColumns(left, right, paper.chars);
        expect(lines.first.length, paper.chars);
        expect(lines.first, endsWith(right));
        for (final l in lines.skip(1)) {
          expect(l.length, lessThanOrEqualTo(paper.chars - right.length - 1));
        }
      });
    }

    test('empty right column is plain wrapping', () {
      expect(twoColumns('Hello', '', 32), ['Hello']);
    });
  });

  group('render mode', () {
    test('Latin tickets use text mode, Arabic tickets use raster', () {
      const latin = TicketDocument([TicketText('2 x Classic Burger')]);
      const arabic = TicketDocument([TicketText('2 × برجر')]);
      expect(containsArabic('Classic'), isFalse);
      expect(containsArabic('برجر كلاسيك'), isTrue);
      expect(renderModeFor(latin), TicketRenderMode.text);
      expect(renderModeFor(arabic), TicketRenderMode.raster);
      expect(renderModeFor(latin, forceRaster: true), TicketRenderMode.raster);
    });

    test('encoder rasterises Arabic and prints Latin as text', () async {
      final rasterizer = FakeRasterizer();
      final encoder = TicketEncoder(rasterizer: rasterizer);
      const gsV0 = [0x1D, 0x76, 0x30];

      final latin = await encoder.encode(const [
        TicketDocument([TicketText('Hello')]),
      ], PaperWidth.mm58);
      expect(rasterizer.calls, 0);
      expect(indexOfBytes(latin, gsV0), -1);
      expect(indexOfBytes(latin, 'Hello'.codeUnits), greaterThan(0));
      expect(latin.sublist(0, 2), [0x1B, 0x40]);
      expect(latin.sublist(latin.length - 4), [0x1D, 0x56, 66, 0]);

      final arabic = await encoder.encode(const [
        TicketDocument([TicketText('مرحبا')]),
      ], PaperWidth.mm80);
      expect(rasterizer.calls, 1);
      // 576 dots = 72 bytes per row, 16 rows.
      expect(indexOfBytes(arabic, [...gsV0, 0, 72, 0, 16, 0]), greaterThan(0));
      expect(arabic.sublist(arabic.length - 4), [0x1D, 0x56, 66, 0]);
    });

    test('text renderer never prints a line wider than the paper', () {
      const document = TicketDocument([
        TicketText('#K7Q4MZ', size: TicketTextSize.huge, align: TicketAlign.center),
        TicketRow('Placed 12:00', 'Due 12:35'),
        TicketDivider(heavy: true),
      ]);
      final out = EscPosBuilder();
      const TextTicketRenderer(PaperWidth.mm58).writeTo(out, document);
      final text = String.fromCharCodes(out.bytes);
      expect(text, contains('#K7Q4MZ'));
      expect(text, contains('=' * 32));
      expect(text, isNot(contains('=' * 33)));
    });
  });
}
