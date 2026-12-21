import 'dart:convert';

import 'package:customer/src/cart/cart_controller.dart';
import 'package:customer/src/data/key_value_store.dart';
import 'package:customer/src/data/models.dart';
import 'package:customer/src/profile/profile_nudge.dart';
import 'package:customer/src/wallet/vouchers_section.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../storefront/feature_harness.dart';

Widget _home() => Scaffold(
  body: ListView(children: const [ProfileNudgeCard(offerSheetAfterDelivery: true)]),
);

String _memory(DateTime restUntil, {bool sheetShown = false}) => jsonEncode({
  'rest_until': restUntil.toUtc().toIso8601String(),
  'sheet_shown': sheetShown,
});

void main() {
  final key = ProfileNudgeController.keyFor(7);

  group('birthday nudge card', () {
    testWidgets('shows for a signed-in customer without a birthday', (tester) async {
      final container = featureContainer(api: FakeCustomerApi(), session: signedInSession());
      await pumpFeature(tester, container, _home());
      await settle(tester);

      expect(find.byKey(ProfileNudgeKeys.card), findsOneWidget);
      expect(find.text('Add your birthday and get a treat on your day'), findsOneWidget);
      expect(find.byKey(ProfileNudgeKeys.cta), findsOneWidget);
    });

    testWidgets('stays hidden for guests', (tester) async {
      final container = featureContainer(api: FakeCustomerApi());
      await pumpFeature(tester, container, _home());
      await settle(tester);

      expect(find.byKey(ProfileNudgeKeys.card), findsNothing);
    });

    testWidgets('stays hidden once the profile is complete', (tester) async {
      final api = FakeCustomerApi()..meResult = Me.fromJson(meJson(birthday: '1994-05-12'));
      final container = featureContainer(api: api, session: signedInSession());
      await pumpFeature(tester, container, _home());
      await settle(tester);

      expect(find.byKey(ProfileNudgeKeys.card), findsNothing);
    });

    testWidgets('"not now" hides it and rests for three weeks', (tester) async {
      final store = InMemoryKeyValueStore();
      final container = featureContainer(
        api: FakeCustomerApi(),
        session: signedInSession(),
        store: store,
      );
      await pumpFeature(tester, container, _home());
      await settle(tester);

      await tester.tap(find.byKey(ProfileNudgeKeys.dismiss));
      await settle(tester);

      expect(find.byKey(ProfileNudgeKeys.card), findsNothing);
      final saved = jsonDecode(store.values[key]!) as Map<String, Object?>;
      final restUntil = DateTime.parse(saved['rest_until']! as String);
      final days = restUntil.difference(DateTime.now()).inHours / 24;
      expect(days, closeTo(21, 0.1));
      expect(saved['sheet_shown'], isFalse);
    });

    testWidgets('stays away while resting', (tester) async {
      final until = DateTime.now().add(const Duration(days: 9));
      final store = InMemoryKeyValueStore({key: _memory(until)});
      final container = featureContainer(
        api: FakeCustomerApi(),
        session: signedInSession(),
        store: store,
      );
      await pumpFeature(tester, container, _home());
      await settle(tester);

      expect(find.byKey(ProfileNudgeKeys.card), findsNothing);
    });

    testWidgets('comes back once the rest is over', (tester) async {
      final until = DateTime.now().subtract(const Duration(days: 1));
      final store = InMemoryKeyValueStore({key: _memory(until)});
      final container = featureContainer(
        api: FakeCustomerApi(),
        session: signedInSession(),
        store: store,
      );
      await pumpFeature(tester, container, _home());
      await settle(tester);

      expect(find.byKey(ProfileNudgeKeys.card), findsOneWidget);
    });

    testWidgets('offers the sheet once after the first delivered order', (tester) async {
      final store = InMemoryKeyValueStore();
      final api = FakeCustomerApi()..meResult = Me.fromJson(meJson(deliveredOrders: 1));
      final container = featureContainer(api: api, session: signedInSession(), store: store);
      await pumpFeature(tester, container, _home());
      await settle(tester);
      expect(find.byKey(ProfileNudgeKeys.sheet), findsNothing);

      await tester.pump(ProfileNudgeCard.sheetDelay);
      await settle(tester);
      expect(find.byKey(ProfileNudgeKeys.sheet), findsOneWidget);
      expect(find.byKey(ProfileNudgeKeys.name), findsOneWidget);
      expect(find.byKey(ProfileNudgeKeys.birthday), findsOneWidget);
      final saved = jsonDecode(store.values[key]!) as Map<String, Object?>;
      expect(saved['sheet_shown'], isTrue);

      await tester.tap(find.byKey(ProfileNudgeKeys.later));
      await settle(tester);
      expect(find.byKey(ProfileNudgeKeys.sheet), findsNothing);
      expect(api.calls, isNot(contains('updateMe')));
    });

    testWidgets('no sheet when it was already shown', (tester) async {
      final past = DateTime.now().subtract(const Duration(days: 30));
      final store = InMemoryKeyValueStore({key: _memory(past, sheetShown: true)});
      final api = FakeCustomerApi()..meResult = Me.fromJson(meJson(deliveredOrders: 3));
      final container = featureContainer(api: api, session: signedInSession(), store: store);
      await pumpFeature(tester, container, _home());
      await settle(tester);
      await tester.pump(ProfileNudgeCard.sheetDelay);
      await settle(tester);

      expect(find.byKey(ProfileNudgeKeys.sheet), findsNothing);
      expect(find.byKey(ProfileNudgeKeys.card), findsOneWidget);
    });
  });

  group('wallet vouchers', () {
    final treat = PersonalCoupon(
      code: 'BIRTHDAY-7KQ2MX',
      reason: 'birthday',
      title: 'Your birthday treat',
      type: CouponType.percent,
      value: 20,
      expiresAt: DateTime.utc(2026, 12, 27, 20, 59, 59),
    );

    testWidgets('shows the birthday treat and puts it on the basket', (tester) async {
      final api = FakeCustomerApi()..couponsResult = [treat];
      final container = featureContainer(api: api, session: signedInSession());
      final router = await pumpFeature(
        tester,
        container,
        const Scaffold(body: SingleChildScrollView(child: VouchersSection(currency: 'QAR'))),
      );
      await settle(tester);

      expect(find.byKey(VoucherKeys.section), findsOneWidget);
      expect(find.text('Your birthday treat'), findsOneWidget);
      expect(find.text('HAPPY BIRTHDAY'), findsOneWidget);

      await tester.tap(find.byKey(VoucherKeys.use(treat.code)));
      await settle(tester);

      expect(container.read(cartControllerProvider).couponCode, treat.code);
      expect(locationOf(router), '/');
    });

    testWidgets('stays hidden without vouchers', (tester) async {
      final container = featureContainer(api: FakeCustomerApi(), session: signedInSession());
      await pumpFeature(
        tester,
        container,
        const Scaffold(body: SingleChildScrollView(child: VouchersSection(currency: 'QAR'))),
      );
      await settle(tester);

      expect(find.byKey(VoucherKeys.section), findsNothing);
    });
  });
}
