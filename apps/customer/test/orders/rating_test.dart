import 'package:customer/src/data/data_providers.dart';
import 'package:customer/src/data/key_value_store.dart';
import 'package:customer/src/data/models.dart';
import 'package:customer/src/orders/order_detail_screen.dart';
import 'package:customer/src/orders/rating_sheet.dart';
import 'package:customer/src/session/session_controller.dart';
import 'package:customer/src/shared/url_opener.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../storefront/feature_harness.dart';

const _reviewUrl = 'https://g.page/r/burger-house-olaya/review';

/// A signed-in container; links "opened" land in [opened].
ProviderContainer _container(FakeCustomerApi api, {List<Uri>? opened}) {
  final container = ProviderContainer(
    overrides: [
      customerApiProvider.overrideWithValue(api),
      keyValueStoreProvider.overrideWithValue(InMemoryKeyValueStore()),
      sessionControllerProvider.overrideWith(() => FakeSession(signedInSession(ordersCount: 1))),
      urlOpenerProvider.overrideWithValue((uri) async {
        opened?.add(uri);
        return true;
      }),
    ],
  );
  addTearDown(container.dispose);
  return container;
}

/// Opens the order with `?rate=1`, so the sheet opens by itself.
Future<void> _openAskingToRate(
  WidgetTester tester,
  ProviderContainer container,
  double width,
) async {
  await pumpFeature(
    tester,
    container,
    const OrderDetailScreen(code: 'A1B2C3', askToRate: true),
    width: width,
  );
  await settle(tester);
}

Future<void> _rateFiveStars(WidgetTester tester) async {
  await tester.tap(find.byKey(RatingKeys.foodStar(5)));
  await tester.pump();
  await tester.tap(find.byKey(RatingKeys.submit));
  await settle(tester);
}

/// Records what the app copies to the clipboard.
List<String> _mockClipboard(WidgetTester tester) {
  final copied = <String>[];
  final messenger = tester.binding.defaultBinaryMessenger
    ..setMockMethodCallHandler(SystemChannels.platform, (call) async {
      if (call.method == 'Clipboard.setData') {
        final args = call.arguments as Map<Object?, Object?>;
        copied.add(args['text']! as String);
      }
      return null;
    });
  addTearDown(() => messenger.setMockMethodCallHandler(SystemChannels.platform, null));
  return copied;
}

void main() {
  group('?rate=1', () {
    testWidgets('opens the rating sheet by itself, once', (tester) async {
      final api = FakeCustomerApi()..history = [order(canRate: true)];
      final container = _container(api);
      await _openAskingToRate(tester, container, 360);

      expect(find.byKey(RatingKeys.submit), findsOneWidget);
      expect(find.text('Rate your order'), findsOneWidget);
      expect(container.read(autoRatingPromptsProvider), contains('A1B2C3'));
      expect(tester.takeException(), isNull);
    });

    testWidgets('does nothing when the order cannot be rated', (tester) async {
      final api = FakeCustomerApi()..history = [order()];
      final container = _container(api);
      await _openAskingToRate(tester, container, 360);

      expect(find.byKey(RatingKeys.submit), findsNothing);
      expect(tester.takeException(), isNull);
    });

    testWidgets('a plain rating closes the sheet with thanks as before', (tester) async {
      final api = FakeCustomerApi()..history = [order(canRate: true)];
      final container = _container(api);
      await _openAskingToRate(tester, container, 360);

      await _rateFiveStars(tester);

      expect(api.calls, contains('rate:A1B2C3:5'));
      expect(find.byKey(RatingKeys.submit), findsNothing);
      expect(find.byKey(RatingKeys.thanks), findsNothing);
      expect(tester.takeException(), isNull);
    });
  });

  for (final width in [360.0, 1280.0]) {
    testWidgets('a great rating invites a Google review at $width', (tester) async {
      final opened = <Uri>[];
      final api = FakeCustomerApi()
        ..history = [order(canRate: true)]
        ..rateResult = const OrderRating(foodStars: 5, reviewUrl: _reviewUrl);
      final container = _container(api, opened: opened);
      await _openAskingToRate(tester, container, width);

      await _rateFiveStars(tester);

      expect(find.byKey(RatingKeys.thanks), findsOneWidget);
      expect(find.text('Thank you!'), findsOneWidget);
      expect(find.text('Review us on Google'), findsOneWidget);
      expect(find.text('Maybe later'), findsOneWidget);
      expect(tester.takeException(), isNull);

      await tester.tap(find.byKey(RatingKeys.review));
      await settle(tester);

      expect(opened, [Uri.parse(_reviewUrl)]);
      expect(find.byKey(RatingKeys.thanks), findsNothing);
      expect(tester.takeException(), isNull);
    });

    testWidgets('a poor rating apologises with a coupon at $width', (tester) async {
      final copied = _mockClipboard(tester);
      final api = FakeCustomerApi()
        ..history = [order(canRate: true)]
        ..rateResult = OrderRating(
          foodStars: 2,
          apologyCoupon: RewardCoupon(
            code: 'SORRY-7K2',
            type: CouponType.percent,
            value: 20,
            expiresAt: DateTime.utc(2026, 12, 31, 12),
          ),
        );
      final container = _container(api);
      await _openAskingToRate(tester, container, width);

      await tester.tap(find.byKey(RatingKeys.foodStar(2)));
      await tester.pump();
      await tester.tap(find.byKey(RatingKeys.submit));
      await settle(tester);

      expect(find.byKey(RatingKeys.apology), findsOneWidget);
      expect(find.text("We're sorry"), findsOneWidget);
      expect(find.text('SORRY-7K2'), findsOneWidget);
      expect(find.text('20% off your next order'), findsOneWidget);
      expect(find.text('Valid until 31/12/2026'), findsOneWidget);
      expect(find.byKey(RatingKeys.review), findsNothing);
      expect(tester.takeException(), isNull);

      await tester.tap(find.byKey(RatingKeys.copyCoupon));
      await settle(tester, frames: 3);

      expect(copied, ['SORRY-7K2']);
      expect(find.text('Code copied'), findsOneWidget);

      await tester.tap(find.byKey(RatingKeys.done));
      await settle(tester);

      expect(find.byKey(RatingKeys.apology), findsNothing);
      expect(tester.takeException(), isNull);
    });
  }

  group('coupon wording', () {
    testWidgets('names what each coupon type gives', (tester) async {
      final container = _container(FakeCustomerApi());
      final texts = <CouponType, String>{};
      await pumpFeature(
        tester,
        container,
        Builder(
          builder: (context) {
            for (final type in CouponType.values) {
              texts[type] = couponValueText(
                context,
                RewardCoupon(code: 'X', type: type, value: type == CouponType.fixed ? 1500 : 15),
                'SAR',
              );
            }
            return const SizedBox.shrink();
          },
        ),
      );

      expect(texts[CouponType.percent], '15% off your next order');
      expect(texts[CouponType.fixed], contains('15.00'));
      expect(texts[CouponType.freeDelivery], 'Free delivery on your next order');
      expect(texts[CouponType.bogo], 'Buy one, get one free');
      expect(texts[CouponType.other], 'A treat on your next order');
    });
  });
}
