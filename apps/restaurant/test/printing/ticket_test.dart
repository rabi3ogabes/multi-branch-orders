import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/printing/ticket.dart';
import 'package:restaurant/src/printing/ticket_document.dart';

import 'fixtures.dart';

void main() {
  group('TicketData.fromOrderJson', () {
    final ticket = TicketData.fromOrderJson(sampleOrderJson(), brandName: 'Burger House');

    test('reads the header fields', () {
      expect(ticket.code, 'K7Q4MZ');
      expect(ticket.type, TicketOrderType.delivery);
      expect(ticket.brandName, 'Burger House');
      expect(ticket.branchName, 'Olaya');
      expect(ticket.placedAt, DateTime.utc(2026, 12, 16, 12));
      expect(ticket.promisedAt, DateTime.utc(2026, 12, 16, 12, 35));
      expect(ticket.customerName, 'Sara');
      expect(ticket.customerPhoneLast4, '4821');
      expect(ticket.notes, 'Please ring twice');
      expect(ticket.deliveryAddress, 'Tahlia St 12, 7, 2, 5, Green door');
    });

    test('reads lines with options and notes', () {
      expect(ticket.lines, hasLength(2));
      expect(ticket.lines.first.quantity, 2);
      expect(ticket.lines.first.name, 'Classic Burger');
      expect(ticket.lines.first.options, ['Cheese']);
      expect(ticket.lines.first.notes, 'No onions');
      expect(ticket.lines.first.lineTotal, 3600);
      expect(ticket.lines.last.notes, isNull);
      expect(ticket.itemCount, 3);
    });

    test('reads money and payment', () {
      expect(ticket.currency, 'SAR');
      expect(ticket.subtotal, 5400);
      expect(ticket.deliveryFee, 1000);
      expect(ticket.discount, 200);
      expect(ticket.total, 6200);
      expect(ticket.paymentMethod, 'cash');
      expect(ticket.paymentStatus, 'pending');
    });

    test('tolerates a minimal order and missing staff fields', () {
      final minimal = TicketData.fromOrderJson(const {'code': 'AB12CD', 'type': 'pickup'});
      expect(minimal.type, TicketOrderType.pickup);
      expect(minimal.lines, isEmpty);
      expect(minimal.customerName, isNull);
      expect(minimal.branchName, '');
    });

    test('rejects an order without a code', () {
      expect(() => TicketData.fromOrderJson(const {'type': 'pickup'}), throwsFormatException);
    });
  });

  group('kitchen ticket', () {
    final ticket = TicketData.fromOrderJson(sampleOrderJson(), brandName: 'Burger House');
    final document = TicketLayouts.kitchen(ticket);
    final text = document.plainText;

    test('shows the code, quantities, options and notes', () {
      expect(text, contains('#K7Q4MZ'));
      expect(text, contains('2 × Classic Burger'));
      expect(text, contains('+ Cheese'));
      expect(text, contains('No onions'));
      expect(text, contains('Please ring twice'));
      expect(text, contains('DELIVERY'));
      expect(text, contains('Sara'));
    });

    test('prints the order code huge', () {
      final code = document.blocks.whereType<TicketText>().firstWhere(
        (b) => b.text == '#K7Q4MZ',
      );
      expect(code.size, TicketTextSize.huge);
    });

    test('highlights item notes and the order note', () {
      final highlighted = document.blocks
          .whereType<TicketText>()
          .where((b) => b.highlight)
          .map((b) => b.text)
          .join('|');
      expect(highlighted, contains('No onions'));
      expect(highlighted, contains('NOTE'));
    });

    test('contains no prices', () {
      expect(text, isNot(contains('SAR')));
      for (final amount in ['36.00', '18.00', '54.00', '62.00', '10.00', '2.00', '3.00']) {
        expect(text, isNot(contains(amount)));
      }
      final rightColumn = document.blocks.whereType<TicketRow>().map((r) => r.right).join();
      expect(rightColumn, isNot(contains('.')));
    });

    test('Latin kitchen ticket stays in text mode', () {
      expect(document.needsRaster, isFalse);
    });
  });

  group('customer receipt', () {
    final ticket = TicketData.fromOrderJson(sampleOrderJson(), brandName: 'Burger House');
    final document = TicketLayouts.receipt(ticket);
    final rows = {
      for (final r in document.blocks.whereType<TicketRow>()) r.left: r.right,
    };

    test('prices every line', () {
      expect(rows['2 × Classic Burger'], 'SAR 36.00');
      expect(rows['1 × Fries'], 'SAR 18.00');
    });

    test('adds up the totals', () {
      expect(rows['Subtotal'], 'SAR 54.00');
      expect(rows['Delivery'], 'SAR 10.00');
      expect(rows['Discount'], '-SAR 2.00');
      expect(rows['TOTAL'], 'SAR 62.00');
      final total = document.blocks.whereType<TicketRow>().firstWhere((r) => r.left == 'TOTAL');
      expect(total.bold, isTrue);
    });

    test('shows payment method and status', () {
      expect(rows['Cash'], 'To collect');
    });

    test('shows brand, branch and address', () {
      expect(document.plainText, contains('Burger House'));
      expect(document.plainText, contains('Olaya'));
      expect(document.plainText, contains('Tahlia St 12'));
    });

    test('omits zero delivery fee and discount', () {
      final pickup = TicketData(
        code: 'P1',
        type: TicketOrderType.pickup,
        placedAt: DateTime.utc(2026),
        lines: const [TicketLine(quantity: 1, name: 'Tea', unitPrice: 500, lineTotal: 500)],
        subtotal: 500,
        total: 500,
        paymentMethod: 'card',
        paymentStatus: 'paid',
      );
      final r = {
        for (final row in TicketLayouts.receipt(pickup).blocks.whereType<TicketRow>())
          row.left: row.right,
      };
      expect(r.containsKey('Delivery'), isFalse);
      expect(r.containsKey('Discount'), isFalse);
      expect(r['Card'], 'Paid');
    });
  });

  group('drive-thru ticket', () {
    Map<String, Object?> driveThruJson() => sampleOrderJson()
      ..['type'] = 'drive_thru'
      ..['delivery'] = null
      ..['drive_thru'] = {
        'vehicle': {'plate': '123456', 'color': 'White', 'make': 'Land Cruiser'},
        'lane': 2,
        'lane_name': 'Lane 2',
        'lanes': ['Lane 1', 'Lane 2'],
        'on_the_way_at': null,
        'arrived_at': null,
      };

    final ticket = TicketData.fromOrderJson(driveThruJson(), brandName: 'Burger House');

    test('reads the type and the car', () {
      expect(ticket.type, TicketOrderType.driveThru);
      expect(ticket.deliveryAddress, isNull);
      expect(ticket.car!.plate, '123456');
      expect(ticket.carLine, 'White Land Cruiser · 123456 · Lane 2');
    });

    test('the kitchen ticket prints DRIVE-THRU and the car under the code', () {
      final blocks = TicketLayouts.kitchen(ticket).blocks.whereType<TicketText>().toList();
      expect(blocks[0].text, 'DRIVE-THRU');
      expect(blocks[1].text, '#K7Q4MZ');
      expect(blocks[2].text, 'White Land Cruiser · 123456 · Lane 2');
      expect(blocks[2].bold, isTrue);
    });

    test('the receipt prints the car instead of an address', () {
      final text = TicketLayouts.receipt(ticket).plainText;
      expect(text, contains('DRIVE-THRU'));
      expect(text, contains('White Land Cruiser · 123456 · Lane 2'));
      expect(text, isNot(contains('Address')));
    });

    test('without lane or make it prints what it knows', () {
      final json = driveThruJson()
        ..['drive_thru'] = {
          'vehicle': {'plate': '778899', 'color': 'Black', 'make': null},
          'lane': null,
          'lane_name': null,
        };
      expect(TicketData.fromOrderJson(json).carLine, 'Black · 778899');
    });

    test('the type label is localised', () {
      final labels = TicketLabels.localized(
        (key) => key == 'restaurant.printing.ticket.drive_thru' ? 'سيارة' : key,
      );
      expect(labels.orderType(TicketOrderType.driveThru), 'سيارة');
      expect(TicketLayouts.kitchen(ticket, labels: labels).needsRaster, isTrue);
    });
  });

  group('localised labels', () {
    test('Arabic labels make the ticket rasterise', () {
      final ticket = TicketData.fromOrderJson(sampleOrderJson());
      final labels = TicketLabels.localized(
        (key) => key.endsWith('.delivery') ? 'توصيل' : key,
      );
      expect(TicketLayouts.kitchen(ticket, labels: labels).needsRaster, isTrue);
    });

    test('Arabic item names make the ticket rasterise', () {
      final json = sampleOrderJson();
      final items = (json['items']! as List<Object?>).cast<Map<String, Object?>>();
      items.first['name'] = 'برجر كلاسيك';
      final ticket = TicketData.fromOrderJson(json);
      expect(TicketLayouts.kitchen(ticket).needsRaster, isTrue);
      expect(TicketLayouts.receipt(ticket).isRtl, isTrue);
    });
  });

  group('formatting', () {
    test('formatMoney uses the currency minor unit', () {
      expect(formatMoney(6200, 'SAR'), 'SAR 62.00');
      expect(formatMoney(5, 'SAR'), 'SAR 0.05');
      expect(formatMoney(0, 'SAR'), 'SAR 0.00');
      expect(formatMoney(-200, 'SAR'), '-SAR 2.00');
      expect(formatMoney(1500, 'KWD'), 'KWD 1.500');
      expect(formatMoney(1200, 'JPY'), 'JPY 1200');
    });

    test('test page ruler matches the paper width', () {
      for (final paper in PaperWidth.values) {
        final page = TicketLayouts.testPage(paper: paper, now: DateTime(2026, 12, 16, 9, 5));
        final ruler = page.blocks.whereType<TicketText>().firstWhere(
          (b) => b.text.startsWith('1234'),
        );
        expect(ruler.text.length, paper.chars);
        expect(page.plainText, contains('2026-12-16 09:05'));
      }
    });
  });
}
