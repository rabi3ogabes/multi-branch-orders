import 'package:flutter/foundation.dart';

import 'ticket_document.dart';

/// Delivery, pickup or drive-thru.
enum TicketOrderType {
  delivery,
  pickup,
  driveThru;

  static TicketOrderType parse(Object? value) => switch (value) {
    'pickup' => TicketOrderType.pickup,
    'drive_thru' => TicketOrderType.driveThru,
    _ => TicketOrderType.delivery,
  };
}

/// A drive-thru customer's car, as the window looks for it.
@immutable
class TicketCar {
  const TicketCar({this.plate = '', this.color, this.make, this.lane});

  /// Reads `drive_thru` from the order JSON. Null when it is missing.
  static TicketCar? fromJson(Object? value) {
    if (value is! Map<Object?, Object?>) return null;
    final json = value.cast<String, Object?>();
    final vehicle = _map(json['vehicle']);
    return TicketCar(
      plate: _blankToNull(_string(vehicle['plate'])) ?? '',
      color: _blankToNull(_string(vehicle['color'])),
      make: _blankToNull(_string(vehicle['make'])),
      lane: _blankToNull(_string(json['lane_name'])),
    );
  }

  final String plate;

  /// Already in the ticket's language when it is a known colour.
  final String? color;
  final String? make;

  /// The lane's name, e.g. "Lane 2".
  final String? lane;

  /// `White Land Cruiser · 123456 · Lane 2`; empty when nothing is known.
  String get line {
    final car = [?color, ?make].join(' ');
    return [car, plate, lane ?? ''].where((part) => part.isNotEmpty).join(' · ');
  }
}

/// One ordered product.
@immutable
class TicketLine {
  const TicketLine({
    required this.quantity,
    required this.name,
    this.options = const [],
    this.notes,
    this.unitPrice = 0,
    this.lineTotal = 0,
  });

  factory TicketLine.fromJson(Map<String, Object?> json) {
    final options = <String>[];
    final rawOptions = json['options'];
    if (rawOptions is List<Object?>) {
      for (final o in rawOptions) {
        if (o is Map<Object?, Object?>) {
          final name = _string(o['name']);
          if (name != null && name.isNotEmpty) options.add(name);
        } else if (o is String && o.isNotEmpty) {
          options.add(o);
        }
      }
    }
    final quantity = _int(json['quantity']) ?? 1;
    final unitPrice = _int(json['unit_price']) ?? 0;
    return TicketLine(
      quantity: quantity,
      name: _string(json['name']) ?? '',
      options: List.unmodifiable(options),
      notes: _blankToNull(_string(json['notes'])),
      unitPrice: unitPrice,
      lineTotal: _int(json['line_total']) ?? unitPrice * quantity,
    );
  }

  final int quantity;
  final String name;

  /// Chosen options, already localised (e.g. "Cheese", "Large").
  final List<String> options;
  final String? notes;

  /// Minor units, options included.
  final int unitPrice;

  /// Minor units.
  final int lineTotal;
}

/// Everything a kitchen ticket or a customer receipt shows.
///
/// Built from the API order JSON (`OrderResource`) with [TicketData.fromOrderJson].
@immutable
class TicketData {
  const TicketData({
    required this.code,
    required this.type,
    required this.placedAt,
    required this.lines,
    this.brandName = '',
    this.branchName = '',
    this.promisedAt,
    this.customerName,
    this.customerPhoneLast4,
    this.deliveryAddress,
    this.car,
    this.notes,
    this.currency = 'SAR',
    this.subtotal = 0,
    this.deliveryFee = 0,
    this.discount = 0,
    this.total = 0,
    this.paymentMethod = 'cash',
    this.paymentStatus = 'pending',
  });

  /// Parses an order as returned by `GET /orders/{code}` or the live board.
  ///
  /// The order JSON carries `brand_id` only, so pass [brandName] (from the
  /// selected branch, contract E1). [branchName] falls back to `branch.name`.
  /// Throws [FormatException] when `code` is missing.
  factory TicketData.fromOrderJson(
    Map<String, Object?> json, {
    String? brandName,
    String? branchName,
  }) {
    final code = _string(json['code']);
    if (code == null || code.isEmpty) {
      throw const FormatException('Order JSON has no code');
    }
    final timing = _map(json['timing']);
    final money = _map(json['money']);
    final payment = _map(json['payment']);
    final customer = _map(json['customer']);
    final branch = _map(json['branch']);
    final delivery = _map(json['delivery']);

    final lines = <TicketLine>[];
    final rawItems = json['items'];
    if (rawItems is List<Object?>) {
      for (final item in rawItems) {
        if (item is Map<Object?, Object?>) {
          lines.add(TicketLine.fromJson(item.cast<String, Object?>()));
        }
      }
    }

    return TicketData(
      code: code,
      type: TicketOrderType.parse(json['type']),
      placedAt: _date(timing['placed_at']) ?? DateTime.now(),
      promisedAt: _date(timing['promised_at']),
      lines: List.unmodifiable(lines),
      brandName: brandName ?? '',
      branchName: branchName ?? _string(branch['name']) ?? '',
      customerName: _blankToNull(_string(customer['name'])),
      customerPhoneLast4: _blankToNull(_string(customer['phone_last4'])),
      deliveryAddress: _address(delivery['address']),
      car: TicketCar.fromJson(json['drive_thru']),
      notes: _blankToNull(_string(json['notes'])),
      currency: _string(money['currency']) ?? 'SAR',
      subtotal: _int(money['subtotal']) ?? 0,
      deliveryFee: _int(money['delivery_fee']) ?? 0,
      discount: _int(money['discount']) ?? 0,
      total: _int(money['total']) ?? 0,
      paymentMethod: _string(payment['method']) ?? 'cash',
      paymentStatus: _string(payment['status']) ?? 'pending',
    );
  }

  final String code;
  final TicketOrderType type;
  final DateTime placedAt;
  final DateTime? promisedAt;
  final List<TicketLine> lines;
  final String brandName;
  final String branchName;
  final String? customerName;
  final String? customerPhoneLast4;

  /// One line, e.g. "Olaya St 12, floor 2, apt 5".
  final String? deliveryAddress;

  /// Drive-thru only: the car and lane, printed instead of an address.
  final TicketCar? car;
  final String? notes;
  final String currency;

  /// Money in minor units.
  final int subtotal;
  final int deliveryFee;
  final int discount;
  final int total;

  /// `cash` | `card`.
  final String paymentMethod;

  /// `pending` | `authorized` | `paid` | `voided` | `refunded` | `failed`.
  final String paymentStatus;

  int get itemCount => lines.fold(0, (sum, l) => sum + l.quantity);

  /// [car]'s line for a drive-thru ticket, or null when there is nothing
  /// to print.
  String? get carLine {
    final line = car?.line ?? '';
    return type == TicketOrderType.driveThru && line.isNotEmpty ? line : null;
  }
}

/// Words printed on tickets. English by default; use [TicketLabels.localized]
/// with the app's translator so Arabic branches get Arabic tickets.
@immutable
class TicketLabels {
  const TicketLabels({
    this.delivery = 'DELIVERY',
    this.pickup = 'PICKUP',
    this.driveThru = 'DRIVE-THRU',
    this.order = 'Order',
    this.placed = 'Placed',
    this.promised = 'Due',
    this.customer = 'Customer',
    this.address = 'Address',
    this.notes = 'NOTE',
    this.items = 'items',
    this.subtotal = 'Subtotal',
    this.deliveryFee = 'Delivery',
    this.discount = 'Discount',
    this.total = 'TOTAL',
    this.cash = 'Cash',
    this.card = 'Card',
    this.paid = 'Paid',
    this.unpaid = 'To collect',
    this.refunded = 'Refunded',
    this.thankYou = 'Thank you!',
    this.testTitle = 'TEST PRINT',
    this.testBody = 'Your printer is ready for orders.',
    this.paper = 'Paper',
  });

  /// Reads every label through [t], a translator such as `(k) => k.tr()`.
  /// Keys live under `restaurant.printing.ticket.*`.
  factory TicketLabels.localized(String Function(String key) t) {
    String k(String name) => t('restaurant.printing.ticket.$name');
    return TicketLabels(
      delivery: k('delivery'),
      pickup: k('pickup'),
      driveThru: k('drive_thru'),
      order: k('order'),
      placed: k('placed'),
      promised: k('promised'),
      customer: k('customer'),
      address: k('address'),
      notes: k('notes'),
      items: k('items'),
      subtotal: k('subtotal'),
      deliveryFee: k('delivery_fee'),
      discount: k('discount'),
      total: k('total'),
      cash: k('cash'),
      card: k('card'),
      paid: k('paid'),
      unpaid: k('unpaid'),
      refunded: k('refunded'),
      thankYou: k('thank_you'),
      testTitle: k('test_title'),
      testBody: k('test_body'),
      paper: k('paper'),
    );
  }

  final String delivery;
  final String pickup;
  final String driveThru;
  final String order;
  final String placed;
  final String promised;
  final String customer;
  final String address;
  final String notes;
  final String items;
  final String subtotal;
  final String deliveryFee;
  final String discount;
  final String total;
  final String cash;
  final String card;
  final String paid;
  final String unpaid;
  final String refunded;
  final String thankYou;
  final String testTitle;
  final String testBody;
  final String paper;

  String orderType(TicketOrderType type) => switch (type) {
    TicketOrderType.delivery => delivery,
    TicketOrderType.pickup => pickup,
    TicketOrderType.driveThru => driveThru,
  };

  String paymentMethod(String method) => switch (method) {
    'cash' => cash,
    'card' => card,
    _ => method,
  };

  String paymentStatus(String status) => switch (status) {
    'paid' || 'authorized' => paid,
    'refunded' || 'voided' => refunded,
    _ => unpaid,
  };
}

/// The two ticket layouts plus the printer test page.
abstract final class TicketLayouts {
  /// For the kitchen: huge code, huge quantities, options indented, notes
  /// highlighted. Never shows prices.
  static TicketDocument kitchen(TicketData t, {TicketLabels labels = const TicketLabels()}) {
    final blocks = <TicketBlock>[
      TicketText(
        labels.orderType(t.type),
        align: TicketAlign.center,
        bold: true,
        size: TicketTextSize.tall,
        highlight: true,
      ),
      TicketText(
        '#${t.code}',
        align: TicketAlign.center,
        bold: true,
        size: TicketTextSize.huge,
      ),
      // The bag goes to this car: print it big, under the code.
      if (t.carLine case final car?)
        TicketText(car, align: TicketAlign.center, bold: true, size: TicketTextSize.tall),
      if (_header(t).isNotEmpty) TicketText(_header(t), align: TicketAlign.center),
      TicketRow(
        '${labels.placed} ${formatClock(t.placedAt)}',
        t.promisedAt == null ? '' : '${labels.promised} ${formatClock(t.promisedAt!)}',
        bold: true,
      ),
      if (_customer(t).isNotEmpty) TicketText('${labels.customer}: ${_customer(t)}'),
      const TicketDivider(heavy: true),
    ];

    for (final line in t.lines) {
      blocks.add(
        TicketText(
          '${line.quantity} × ${line.name}',
          bold: true,
          size: TicketTextSize.large,
        ),
      );
      for (final option in line.options) {
        blocks.add(TicketText('    + $option', bold: true, size: TicketTextSize.tall));
      }
      if (line.notes != null) {
        blocks.add(
          TicketText(
            '    >> ${line.notes}',
            bold: true,
            size: TicketTextSize.tall,
            highlight: true,
          ),
        );
      }
      blocks.add(const TicketFeed());
    }

    blocks.add(const TicketDivider());
    if (t.notes != null) {
      blocks
        ..add(TicketText(labels.notes, bold: true, size: TicketTextSize.tall, highlight: true))
        ..add(TicketText(t.notes!, bold: true, size: TicketTextSize.tall))
        ..add(const TicketDivider());
    }
    blocks.add(
      TicketText('${t.itemCount} ${labels.items}', align: TicketAlign.center, bold: true),
    );
    return TicketDocument(List.unmodifiable(blocks));
  }

  /// For the customer: prices, totals and payment.
  static TicketDocument receipt(TicketData t, {TicketLabels labels = const TicketLabels()}) {
    String money(int minor) => formatMoney(minor, t.currency);

    final blocks = <TicketBlock>[
      if (t.brandName.isNotEmpty)
        TicketText(t.brandName, align: TicketAlign.center, bold: true, size: TicketTextSize.large),
      if (t.branchName.isNotEmpty) TicketText(t.branchName, align: TicketAlign.center),
      const TicketFeed(),
      TicketText(
        '${labels.order} #${t.code}',
        align: TicketAlign.center,
        bold: true,
        size: TicketTextSize.tall,
      ),
      TicketText(
        '${labels.orderType(t.type)} · ${formatDateTime(t.placedAt)}',
        align: TicketAlign.center,
      ),
      if (_customer(t).isNotEmpty) TicketText('${labels.customer}: ${_customer(t)}'),
      if (t.type == TicketOrderType.delivery && t.deliveryAddress != null)
        TicketText('${labels.address}: ${t.deliveryAddress}'),
      if (t.carLine case final car?) TicketText(car, align: TicketAlign.center, bold: true),
      const TicketDivider(),
    ];

    for (final line in t.lines) {
      blocks.add(TicketRow('${line.quantity} × ${line.name}', money(line.lineTotal)));
      for (final option in line.options) {
        blocks.add(TicketText('   + $option'));
      }
    }

    blocks
      ..add(const TicketDivider())
      ..add(TicketRow(labels.subtotal, money(t.subtotal)));
    if (t.deliveryFee > 0) blocks.add(TicketRow(labels.deliveryFee, money(t.deliveryFee)));
    if (t.discount > 0) blocks.add(TicketRow(labels.discount, '-${money(t.discount)}'));
    blocks
      ..add(TicketRow(labels.total, money(t.total), bold: true, size: TicketTextSize.tall))
      ..add(const TicketDivider())
      ..add(
        TicketRow(
          labels.paymentMethod(t.paymentMethod),
          labels.paymentStatus(t.paymentStatus),
          bold: true,
        ),
      )
      ..add(const TicketFeed())
      ..add(TicketText(labels.thankYou, align: TicketAlign.center, bold: true));
    return TicketDocument(List.unmodifiable(blocks));
  }

  /// A short page that proves the connection, the paper width and the fonts.
  static TicketDocument testPage({
    required PaperWidth paper,
    String printerName = '',
    TicketLabels labels = const TicketLabels(),
    DateTime? now,
  }) {
    final ruler = List.generate(paper.chars, (i) => '${(i + 1) % 10}').join();
    return TicketDocument([
      TicketText(
        labels.testTitle,
        align: TicketAlign.center,
        bold: true,
        size: TicketTextSize.large,
      ),
      if (printerName.isNotEmpty) TicketText(printerName, align: TicketAlign.center),
      TicketText(formatDateTime(now ?? DateTime.now()), align: TicketAlign.center),
      const TicketDivider(),
      TicketText(ruler),
      TicketRow(labels.paper, '${paper.name.substring(2)} mm · ${paper.chars}'),
      const TicketDivider(),
      TicketText(labels.testBody, align: TicketAlign.center, bold: true),
    ]);
  }

  static String _header(TicketData t) =>
      [t.brandName, t.branchName].where((s) => s.isNotEmpty).join(' · ');

  static String _customer(TicketData t) {
    final name = t.customerName ?? '';
    final phone = t.customerPhoneLast4 == null ? '' : '••${t.customerPhoneLast4}';
    return [name, phone].where((s) => s.isNotEmpty).join(' ');
  }
}

/// ISO 4217 currencies whose minor unit is not 2 digits.
const Map<String, int> _currencyDecimals = {
  'BHD': 3,
  'IQD': 3,
  'JOD': 3,
  'KWD': 3,
  'LYD': 3,
  'OMR': 3,
  'TND': 3,
  'JPY': 0,
  'KRW': 0,
};

/// `formatMoney(6200, 'SAR')` → `SAR 62.00`.
String formatMoney(int minor, String currency) {
  final decimals = _currencyDecimals[currency.toUpperCase()] ?? 2;
  final negative = minor < 0;
  final abs = minor.abs();
  var text = '$abs';
  if (decimals > 0) {
    text = text.padLeft(decimals + 1, '0');
    final split = text.length - decimals;
    text = '${text.substring(0, split)}.${text.substring(split)}';
  }
  return '${negative ? '-' : ''}$currency $text';
}

/// Local wall-clock time, `HH:mm`.
String formatClock(DateTime time) {
  final local = time.toLocal();
  return '${_two(local.hour)}:${_two(local.minute)}';
}

/// Local date and time, `yyyy-MM-dd HH:mm`.
String formatDateTime(DateTime time) {
  final local = time.toLocal();
  return '${local.year}-${_two(local.month)}-${_two(local.day)} ${formatClock(local)}';
}

String _two(int n) => n.toString().padLeft(2, '0');

Map<String, Object?> _map(Object? value) =>
    value is Map<Object?, Object?> ? value.cast<String, Object?>() : const <String, Object?>{};

String? _string(Object? value) => switch (value) {
  final String s => s,
  final num n => '$n',
  _ => null,
};

int? _int(Object? value) => switch (value) {
  final int i => i,
  final num n => n.round(),
  final String s => int.tryParse(s),
  _ => null,
};

DateTime? _date(Object? value) => value is String ? DateTime.tryParse(value) : null;

String? _blankToNull(String? value) =>
    (value == null || value.trim().isEmpty) ? null : value.trim();

String? _address(Object? value) {
  if (value is String) return _blankToNull(value);
  if (value is! Map<Object?, Object?>) return null;
  final a = value.cast<String, Object?>();
  final parts = [
    _string(a['zone']),
    _string(a['street']),
    _string(a['building']),
    _string(a['floor']),
    _string(a['apartment']),
    _string(a['directions']),
  ].whereType<String>().map((s) => s.trim()).where((s) => s.isNotEmpty);
  return _blankToNull(parts.join(', '));
}
