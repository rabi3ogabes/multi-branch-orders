import 'dart:convert';

import 'package:restaurant/src/printing/escpos.dart';
import 'package:restaurant/src/printing/ticket_document.dart';

/// Index of [pattern] in [bytes], or -1.
int indexOfBytes(List<int> bytes, List<int> pattern) {
  for (var i = 0; i <= bytes.length - pattern.length; i++) {
    var match = true;
    for (var j = 0; j < pattern.length; j++) {
      if (bytes[i + j] != pattern[j]) {
        match = false;
        break;
      }
    }
    if (match) return i;
  }
  return -1;
}

class FakeRasterizer implements TicketRasterizer {
  int calls = 0;

  @override
  Future<MonoBitmap> rasterize(TicketDocument document, PaperWidth paper) async {
    calls++;
    return MonoBitmap.generate(paper.dots, 16, (x, y) => x == y);
  }
}

/// An order exactly as `OrderResource` sends it to staff (contract §2 fields included).
Map<String, Object?> sampleOrderJson() {
  const order = <String, Object?>{
    'id': 41,
    'code': 'K7Q4MZ',
    'brand_id': 1,
    'branch_id': 3,
    'branch': {
      'id': 3,
      'name': 'Olaya',
      'phone': '+966500000000',
      'location': {'lat': 24.69, 'lng': 46.68},
    },
    'type': 'delivery',
    'channel': 'app',
    'status': 'pending_acceptance',
    'status_label': 'Waiting for acceptance',
    'is_final': false,
    'can_cancel': false,
    'money': {
      'currency': 'SAR',
      'subtotal': 5400,
      'delivery_fee': 1000,
      'discount': 200,
      'total': 6200,
    },
    'payment': {'method': 'cash', 'status': 'pending'},
    'delivery': {
      'location': {'lat': 24.71, 'lng': 46.67},
      'address': {
        'label': 'Home',
        'street': 'Tahlia St 12',
        'building': '7',
        'floor': '2',
        'apartment': '5',
        'directions': 'Green door',
      },
      'distance_km': 3.2,
    },
    'timing': {
      'placed_at': '2026-12-16T12:00:00Z',
      'accepted_at': null,
      'ready_at': null,
      'promised_at': '2026-12-16T12:35:00Z',
      'delivered_at': null,
      'predicted_prep_min': 14,
      'eta_min': 35,
    },
    'notes': 'Please ring twice',
    'cancel_reason': null,
    'items': [
      {
        'product_id': 10,
        'name': 'Classic Burger',
        'quantity': 2,
        'unit_price': 1800,
        'line_total': 3600,
        'notes': 'No onions',
        'options': [
          {'group': 'Extras', 'name': 'Cheese', 'price_delta': 300},
        ],
      },
      {
        'product_id': 12,
        'name': 'Fries',
        'quantity': 1,
        'unit_price': 1800,
        'line_total': 1800,
        'notes': null,
        'options': <Object?>[],
      },
    ],
    'timeline': [
      {'status': 'pending_acceptance', 'label': 'Waiting', 'at': '2026-12-16T12:00:00Z'},
    ],
    'customer': {'name': 'Sara', 'phone_last4': '4821', 'orders_count': 7},
    'driver': null,
    'elapsed': {'since_placed_sec': 312, 'late_by_sec': 0},
  };
  // Round-trip through JSON so the maps have the same runtime types as an API response.
  return jsonDecode(jsonEncode(order)) as Map<String, Object?>;
}
