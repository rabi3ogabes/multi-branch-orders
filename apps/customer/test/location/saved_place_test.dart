import 'package:customer/src/cart/cart_controller.dart';
import 'package:customer/src/data/models.dart';
import 'package:customer/src/location/location_controller.dart';
import 'package:customer/src/location/saved_place.dart';
import 'package:customer/src/shell/app_shell.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import '../storefront/feature_harness.dart';

const _home = Address(id: 1, label: 'Home', lat: 24.72, lng: 46.69);
const _work = Address(id: 2, label: 'Work', lat: 24.80, lng: 46.60, isDefault: true);

void main() {
  group('savedPlaceFor', () {
    test('no point yet: the default address, else the first', () {
      expect(savedPlaceFor(null, const [_home, _work])?.addressId, 2);
      expect(savedPlaceFor(null, const [_home])?.label, 'Home');
      expect(savedPlaceFor(null, const []), isNull);
    });

    test('a pin on a saved address becomes it; a pin elsewhere stays', () {
      // About 30 m from Home.
      const onHome = PickedLocation(lat: 24.7202, lng: 46.6902);
      expect(savedPlaceFor(onHome, const [_home, _work]), placeOf(_home));
      const elsewhere = PickedLocation(lat: 24.75, lng: 46.70);
      expect(savedPlaceFor(elsewhere, const [_home, _work]), isNull);
    });

    test('a saved address keeps its place and takes a new name', () {
      expect(savedPlaceFor(placeOf(_home), const [_home]), isNull);
      const renamed = Address(id: 1, label: 'Villa', lat: 24.72, lng: 46.69);
      expect(savedPlaceFor(placeOf(_home), const [renamed])?.label, 'Villa');
    });

    test('metresBetween measures the earth', () {
      expect(metresBetween(24.72, 46.69, 24.72, 46.69), 0);
      // 0.01° of latitude is about 1.1 km.
      expect(metresBetween(24.72, 46.69, 24.73, 46.69), closeTo(1112, 5));
    });
  });

  group('checkoutAddressFor', () {
    test('the address the point names or sits on; a point elsewhere stays', () {
      expect(checkoutAddressFor(placeOf(_home), const [_home, _work])?.id, 1);
      // About 30 m from Home.
      expect(checkoutAddressFor(const PickedLocation(lat: 24.7202, lng: 46.6902), const [_home, _work])?.id, 1);
      const elsewhere = PickedLocation(lat: 25.29, lng: 51.53);
      expect(checkoutAddressFor(elsewhere, const [_home, _work]), isNull);
      expect(checkoutAddressFor(null, const [_home])?.id, 1);
      expect(checkoutAddressFor(null, const []), isNull);
    });

    test('signing in on the checkout page picks the default address, else the first', () {
      const elsewhere = PickedLocation(lat: 25.29, lng: 51.53);
      expect(checkoutAddressFor(elsewhere, const [_home, _work], signedInHere: true)?.id, 2);
      expect(checkoutAddressFor(elsewhere, const [_home], signedInHere: true)?.id, 1);
      // The one they are standing at still wins over the default.
      expect(checkoutAddressFor(placeOf(_home), const [_home, _work], signedInHere: true)?.id, 1);
    });
  });

  test('choosing where to deliver takes the cart along', () async {
    final container = featureContainer(api: FakeCustomerApi());
    final cart = container.read(cartControllerProvider.notifier);
    await cart.ready;
    cart.setAddressId(1);
    final location = container.read(locationControllerProvider.notifier);
    await location.ready;

    await location.choose(placeOf(_work));
    expect(container.read(cartControllerProvider).addressId, 2);

    // A pin is no saved address: the order goes to the pin.
    await location.choose(const PickedLocation(lat: 25.29, lng: 51.53));
    expect(container.read(cartControllerProvider).addressId, isNull);
    expect(container.read(locationControllerProvider)?.lat, 25.29);
  });

  group('SavedPlaceGuard', () {
    Future<ProviderContainer> pump(WidgetTester tester, {required FakePositionSource positions}) async {
      final api = FakeCustomerApi()..addressesResult = const [_home];
      final container = featureContainer(api: api, session: signedInSession(), positions: positions);
      await pumpFeature(
        tester,
        container,
        const Scaffold(body: SavedPlaceGuard(child: Center(child: LocationChip()))),
      );
      await settle(tester);
      return container;
    }

    testWidgets('signed in with no point, the chip shows the saved address and confirms it', (tester) async {
      final container = await pump(tester, positions: FakePositionSource());

      expect(container.read(locationControllerProvider)?.addressId, 1);
      expect(find.text('Home'), findsOneWidget);
      expect(find.text('Delivering to Home'), findsOneWidget);
      await tester.pump(const Duration(seconds: 5));
      await tester.pumpAndSettle();
    });

    testWidgets('with the phone far from the saved address, it asks which to use', (tester) async {
      // About 3.3 km north of Home.
      final positions = FakePositionSource()..here = (lat: 24.75, lng: 46.69);
      final container = await pump(tester, positions: positions);

      expect(find.text('Are you at Home?'), findsOneWidget);
      expect(find.text('Your phone is about 3.3 km from this address.'), findsOneWidget);

      await tester.tap(find.text('Deliver to where I am now'));
      await tester.pumpAndSettle();

      final picked = container.read(locationControllerProvider);
      expect(picked?.lat, 24.75);
      expect(picked?.isCurrent, isTrue);
      expect(find.text('Location set'), findsOneWidget);
    });

    testWidgets('keeping the saved address leaves it in place', (tester) async {
      final positions = FakePositionSource()..here = (lat: 24.75, lng: 46.69);
      final container = await pump(tester, positions: positions);

      await tester.tap(find.text('Keep Home'));
      await tester.pumpAndSettle();

      expect(container.read(locationControllerProvider)?.addressId, 1);
      expect(find.text('Are you at Home?'), findsNothing);
    });
  });
}

