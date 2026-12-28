import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/data/models.dart';
import 'package:restaurant/src/manager/order_detail_sheet.dart';

import '../support/translations.dart';

void main() {
  setUpAll(loadEnglishStrings);

  test('a code reads as words', () {
    expect(cancelReasonText('too_busy'), 'Kitchen too busy');
    expect(cancelReasonText('not_accepted'), 'Not accepted in time');
    expect(cancelReasonText('changed_mind'), 'Customer changed their mind');
    expect(cancelReasonText('closing_soon', rejected: true), 'Closing soon');
  });

  test('every reason the app can send has words', () {
    for (final reason in RejectReason.values) {
      expect(cancelReasonText(reason.wire, rejected: true), isNot(reason.wire));
    }
    for (final reason in CancelReason.values) {
      expect(cancelReasonText(reason.wire), isNot(reason.wire));
    }
  });

  test('a reason written by hand, or a code this app does not know, stays as it is', () {
    expect(cancelReasonText('Customer called us.'), 'Customer called us.');
    expect(cancelReasonText('power_cut'), 'power_cut');
  });
}
