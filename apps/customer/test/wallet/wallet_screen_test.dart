import 'package:customer/src/data/models.dart';
import 'package:customer/src/wallet/badges_section.dart';
import 'package:customer/src/wallet/rewards_section.dart';
import 'package:customer/src/wallet/stamps_section.dart';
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
      // An older server sends no tier and no expiry: nothing shows for them.
      expect(find.byKey(WalletKeys.tier), findsNothing);
      expect(find.byKey(WalletKeys.expiring), findsNothing);
      expect(tester.takeException(), isNull);
    });

    testWidgets('shows the tier, the way to the next one and expiring points at $width', (
      tester,
    ) async {
      final api = FakeCustomerApi()
        ..loyaltyResult = Loyalty.fromJson({
          ...loyaltyJson(),
          'tier': {
            'key': 'silver',
            'name': 'Silver',
            'multiplier': 1.5,
            'perks': ['Free delivery every Friday', 'A birthday dessert on us'],
            'min_points': 500,
            'next': {'key': 'gold', 'name': 'Gold', 'points_needed': 400, 'min_points': 1500},
          },
          'expiring': {'points': 120, 'at': '2026-12-31T12:00:00Z'},
        });
      final container = featureContainer(api: api, session: signedInSession(ordersCount: 3));
      await pumpFeature(tester, container, const WalletScreen(), width: width);
      await settle(tester, frames: 12);

      expect(find.byKey(WalletKeys.tier), findsOneWidget);
      expect(find.text('Silver'), findsOneWidget);
      expect(find.text('1.5× points'), findsOneWidget);
      expect(find.text('400 points to Gold'), findsOneWidget);
      expect(find.byKey(WalletKeys.tierProgress), findsOneWidget);
      expect(find.text('Free delivery every Friday'), findsOneWidget);
      expect(find.text('A birthday dessert on us'), findsOneWidget);
      expect(find.byKey(WalletKeys.expiring), findsOneWidget);
      expect(find.text('120 points expire on 31/12/2026'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  }

  testWidgets('the top tier has no next step', (tester) async {
    final api = FakeCustomerApi()
      ..loyaltyResult = Loyalty.fromJson({
        ...loyaltyJson(),
        'tier': {'key': 'platinum', 'name': 'Platinum', 'multiplier': 2, 'perks': <String>[]},
      });
    final container = featureContainer(api: api, session: signedInSession(ordersCount: 3));
    await pumpFeature(tester, container, const WalletScreen());
    await settle(tester, frames: 12);

    expect(find.text('Platinum'), findsOneWidget);
    expect(find.text('2× points'), findsOneWidget);
    expect(find.text("You've reached our top tier. Enjoy every perk."), findsOneWidget);
    expect(find.byKey(WalletKeys.tierProgress), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('lists rewards and swaps points for a code', (tester) async {
    final api = FakeCustomerApi()
      ..rewardsResult = RewardsWallet.fromJson(const {
        'balance': 1240,
        'currency': 'QAR',
        'rewards': [
          {'id': 7, 'kind': 'amount', 'name': 'QAR 10 off', 'points': 400, 'value': 1000, 'can_claim': true},
          {'id': 8, 'kind': 'free_item', 'name': 'Free karak', 'points': 2000, 'can_claim': false},
        ],
        'codes': [
          {'id': 3, 'code': 'REWARD-OLD111', 'name': 'Free delivery', 'kind': 'free_delivery', 'status': 'used'},
        ],
      });
    final container = featureContainer(api: api, session: signedInSession(ordersCount: 3));
    await pumpFeature(tester, container, const WalletScreen());
    await settle(tester, frames: 12);

    expect(find.byKey(RewardKeys.section), findsOneWidget);
    expect(find.text('QAR 10 off'), findsOneWidget);
    expect(find.text('760 more points to go'), findsOneWidget);
    expect(find.text('Used'), findsOneWidget);
    expect(find.byKey(RewardKeys.use(3)), findsNothing);

    await tester.ensureVisible(find.byKey(RewardKeys.claim(7)));
    await tester.tap(find.byKey(RewardKeys.claim(7)));
    await settle(tester, frames: 12);
    await tester.tap(find.byKey(RewardKeys.confirm));
    await settle(tester, frames: 12);

    expect(api.calls, contains('claimReward:7'));
    expect(find.text("It's yours!"), findsOneWidget);
    expect(find.text('REWARD-7KQ2MX'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('shows stamp cards with their progress and earned codes', (tester) async {
    final api = FakeCustomerApi()
      ..stampsResult = StampWallet.fromJson(const {
        'cards': [
          {
            'id': 4,
            'name': 'Burger House stamps',
            'description': 'Five orders, then the fries are on us',
            'kind': 'free_item',
            'required': 5,
            'stamps': 3,
            'filled': 1,
            'min_subtotal': 3000,
            'brand': {'id': 1, 'name': 'Burger House', 'slug': 'burger-house'},
          },
        ],
        'codes': [
          {'id': 9, 'code': 'STAMP-ABC123', 'name': 'Burger House stamps', 'kind': 'free_item', 'status': 'available'},
        ],
      });
    final container = featureContainer(api: api, session: signedInSession(ordersCount: 3));
    await pumpFeature(tester, container, const WalletScreen());
    await settle(tester, frames: 20);

    expect(api.calls, contains('stamps'));
    await tester.ensureVisible(find.byKey(StampKeys.section));
    expect(find.byKey(StampKeys.card(4)), findsOneWidget);
    expect(find.text('Burger House stamps'), findsNWidgets(2));
    expect(find.text('2 more orders to go'), findsOneWidget);
    expect(find.text('Filled ×1'), findsOneWidget);
    for (var i = 0; i < 5; i++) {
      expect(find.byKey(StampKeys.stamp(4, i)), findsOneWidget);
    }
    expect(find.byKey(StampKeys.use(9)), findsOneWidget);
    expect(find.text('STAMP-ABC123'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('shows badges, earned first, and opens the details', (tester) async {
    final api = FakeCustomerApi()
      ..badgesResult = BadgeBoard.fromJson(const {
        'earned': 1,
        'currency': 'QAR',
        'badges': [
          {
            'id': 2,
            'name': 'Explorer',
            'description': 'Tried three of our kitchens',
            'icon': 'explore',
            'rule': 'brands_tried',
            'threshold': 3,
            'progress': 2,
            'bonus_points': 150,
            'earned': false,
          },
          {
            'id': 1,
            'name': 'First bite',
            'icon': 'restaurant',
            'rule': 'orders',
            'threshold': 1,
            'progress': 1,
            'bonus_points': 50,
            'earned': true,
            'earned_at': '2026-12-01T10:00:00Z',
          },
        ],
      });
    final container = featureContainer(api: api, session: signedInSession(ordersCount: 3));
    await pumpFeature(tester, container, const WalletScreen());
    await settle(tester, frames: 20);

    expect(api.calls, contains('badges'));
    await tester.ensureVisible(find.byKey(BadgeKeys.section));
    expect(find.text('1 of 2 earned'), findsOneWidget);
    expect(find.byKey(BadgeKeys.badge(1)), findsOneWidget);
    expect(find.text('+50 pts'), findsOneWidget);
    expect(find.text('2 / 3'), findsOneWidget);
    // Earned first.
    expect(
      tester.getTopLeft(find.byKey(BadgeKeys.badge(1))).dx,
      lessThan(tester.getTopLeft(find.byKey(BadgeKeys.badge(2))).dx),
    );

    await tester.ensureVisible(find.byKey(BadgeKeys.badge(2)));
    await tester.tap(find.byKey(BadgeKeys.badge(2)));
    await settle(tester, frames: 20);
    expect(find.byKey(BadgeKeys.sheet), findsOneWidget);
    expect(find.text('Tried three of our kitchens'), findsOneWidget);
    expect(find.text('1 to go'), findsOneWidget);
    expect(find.text('Unlocking it adds 150 points to your wallet.'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('reloads the points when opening the badges gave one', (tester) async {
    final api = FakeCustomerApi()
      ..badgesResult = BadgeBoard.fromJson(const {
        'earned': 1,
        'awarded_now': 1,
        'badges': [
          {'id': 1, 'name': 'First bite', 'icon': 'restaurant', 'rule': 'orders', 'threshold': 1, 'progress': 1, 'bonus_points': 50, 'earned': true},
        ],
      });
    final container = featureContainer(api: api, session: signedInSession(ordersCount: 3));
    await pumpFeature(tester, container, const WalletScreen());
    await settle(tester, frames: 20);

    expect(api.calls.where((c) => c == 'loyalty').length, 2);
    expect(tester.takeException(), isNull);
  });

  testWidgets('hides badges when the company runs none', (tester) async {
    final api = FakeCustomerApi();
    final container = featureContainer(api: api, session: signedInSession(ordersCount: 3));
    await pumpFeature(tester, container, const WalletScreen());
    await settle(tester, frames: 12);
    expect(find.byKey(BadgeKeys.section), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('hides stamp cards when there are none', (tester) async {
    final api = FakeCustomerApi();
    final container = featureContainer(api: api, session: signedInSession(ordersCount: 3));
    await pumpFeature(tester, container, const WalletScreen());
    await settle(tester, frames: 12);
    expect(find.byKey(StampKeys.section), findsNothing);
    expect(tester.takeException(), isNull);
  });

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
