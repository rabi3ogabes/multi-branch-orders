import 'package:customer/src/wallet/wallet_screen.dart';
import 'package:flutter_test/flutter_test.dart';

import '../storefront/feature_harness.dart';

void main() {
  for (final width in [360.0, 1280.0]) {
    testWidgets('shows balance, referral and ledger at $width', (tester) async {
      final api = FakeCustomerApi();
      final container = featureContainer(api: api, session: signedInSession(ordersCount: 3));
      await pumpFeature(tester, container, const WalletScreen(), width: width);
      await settle(tester, frames: 12);

      expect(api.calls, contains('loyalty'));
      expect(find.byKey(WalletKeys.balance), findsOneWidget);
      expect(find.byKey(WalletKeys.copy), findsOneWidget);
      expect(find.byKey(WalletKeys.share), findsOneWidget);
      expect(find.text('NOURA7'), findsOneWidget);
      expect(find.textContaining('A1B2C3'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  }

  testWidgets('guests are asked to sign in', (tester) async {
    final api = FakeCustomerApi();
    final container = featureContainer(api: api);
    await pumpFeature(tester, container, const WalletScreen());
    await settle(tester);
    expect(find.byKey(WalletKeys.signIn), findsOneWidget);
    expect(api.calls, isNot(contains('loyalty')));
    expect(tester.takeException(), isNull);
  });
}
