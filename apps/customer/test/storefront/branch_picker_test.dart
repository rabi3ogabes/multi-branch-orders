import 'package:customer/src/cart/cart_controller.dart';
import 'package:customer/src/data/key_value_store.dart';
import 'package:customer/src/data/models.dart';
import 'package:customer/src/storefront/branch_picker.dart';
import 'package:customer/src/storefront/storefront_controller.dart';
import 'package:customer/src/storefront/storefront_screen.dart';
import 'package:flutter_test/flutter_test.dart';

import 'feature_harness.dart';

/// The fixture store with two branches to choose from.
Storefront _storeWithBranches({String picked = 'delivery'}) => Storefront.fromJson({
  ...storefrontJson(),
  'picked': picked,
  'branches': [
    {'id': 3, 'name': 'Olaya', 'status': 'open', 'distance_km': 2.4, 'drive_thru': false, 'delivers': true},
    {
      'id': 4,
      'name': 'West Bay',
      'status': 'closed',
      'distance_km': 6.8,
      'opens_at': '2027-01-01T09:00:00Z',
      'drive_thru': true,
      'delivers': false,
    },
  ],
});

void main() {
  test('reads the branches and why the serving one was picked', () {
    final store = _storeWithBranches(picked: 'nearest');

    expect(store.picked, BranchPick.nearest);
    expect(store.branches.map((b) => b.name), ['Olaya', 'West Bay']);
    expect(store.branches.first.delivers, isTrue);
    expect(store.branches.last.isOpen, isFalse);
    expect(store.branches.last.driveThru, isTrue);
    // An older server sends neither: one branch, nothing to choose.
    expect(Storefront.fromJson(storefrontJson()).branches, isEmpty);
    expect(Storefront.fromJson(storefrontJson()).picked, BranchPick.first);
  });

  test('the branch a saved cart was filled at is still the chosen one after a restart', () async {
    final store = InMemoryKeyValueStore();
    final before = featureContainer(api: FakeCustomerApi(), store: store);
    final chosen = Storefront.fromJson({
      ...storefrontJson(),
      'picked': 'chosen',
      'branch': {...(storefrontJson()['branch']! as Map<String, Object?>), 'id': 4},
    });
    final fries = chosen.menu.productById(12)!;
    await before.read(cartControllerProvider.notifier).add(fries, 1, const [], null, store: chosen);
    expect(before.read(cartControllerProvider).branchChosen, isTrue);

    final after = featureContainer(api: FakeCustomerApi(), store: store);
    expect(after.read(chosenBranchProvider('burger-house')), isNull);
    await after.read(cartControllerProvider.notifier).ready;
    await Future<void>.delayed(Duration.zero);
    expect(after.read(chosenBranchProvider('burger-house')), 4);
    expect(after.read(chosenBranchProvider('another-brand')), isNull);

    // Handing the choice back to the app stands.
    after.read(chosenBranchProvider('burger-house').notifier).choose(null);
    expect(after.read(chosenBranchProvider('burger-house')), isNull);
  });

  testWidgets('says which branch serves, and the customer can choose another', (tester) async {
    final api = FakeCustomerApi()..storefronts = {'burger-house': _storeWithBranches()};
    final container = featureContainer(api: api);
    await pumpFeature(tester, container, const StorefrontScreen(slug: 'burger-house'));
    await settle(tester);

    final card = find.byKey(BranchPickerKeys.card);
    expect(card, findsOneWidget);
    expect(find.descendant(of: card, matching: find.text('Delivering from')), findsOneWidget);
    expect(find.descendant(of: card, matching: find.textContaining('Olaya')), findsOneWidget);

    await tester.ensureVisible(find.byKey(BranchPickerKeys.change));
    await tester.tap(find.byKey(BranchPickerKeys.change));
    await settle(tester);
    expect(find.byKey(BranchPickerKeys.sheet), findsOneWidget);
    expect(find.byKey(BranchPickerKeys.nearest), findsOneWidget);
    expect(find.byKey(BranchPickerKeys.option(4)), findsOneWidget);

    await tester.tap(find.byKey(BranchPickerKeys.option(4)));
    await settle(tester);
    expect(container.read(chosenBranchProvider('burger-house')), 4);
    expect(api.calls, contains('storefront:burger-house@4'));

    // "Pick for me" hands the choice back to the app.
    await tester.ensureVisible(find.byKey(BranchPickerKeys.change));
    await tester.tap(find.byKey(BranchPickerKeys.change));
    await settle(tester);
    await tester.tap(find.byKey(BranchPickerKeys.nearest));
    await settle(tester);
    expect(container.read(chosenBranchProvider('burger-house')), isNull);
    expect(tester.takeException(), isNull);
  });

  testWidgets('a chosen branch that does not deliver offers the one that does', (tester) async {
    // The customer picked West Bay, open but out of reach; Olaya delivers.
    final store = Storefront.fromJson({
      ...storefrontJson(),
      'picked': 'chosen',
      'branch': {'id': 4, 'name': 'West Bay', 'status': 'open', 'location': {'lat': 25.3, 'lng': 51.5}, 'distance_km': 6.8, 'opens_at': null},
      'delivery': {'available': false, 'eta_min': null, 'delivery_fee': 0, 'min_order': 0},
      'branches': [
        {'id': 3, 'name': 'Olaya', 'status': 'open', 'distance_km': 2.4, 'drive_thru': false, 'delivers': true},
        {'id': 4, 'name': 'West Bay', 'status': 'open', 'distance_km': 6.8, 'drive_thru': true, 'delivers': false},
      ],
    });
    final api = FakeCustomerApi()..storefronts = {'burger-house': store};
    final container = featureContainer(api: api);
    await tester.runAsync(() => placeCustomer(container));
    await pumpFeature(tester, container, const StorefrontScreen(slug: 'burger-house'));
    await settle(tester);

    final notice = find.byKey(StorefrontKeys.notice);
    expect(find.descendant(of: notice, matching: find.text("This branch doesn't deliver to you")), findsOneWidget);
    expect(find.descendant(of: notice, matching: find.text('Use Olaya')), findsOneWidget);

    await tester.tap(find.byKey(StorefrontKeys.noticeAction));
    await settle(tester);
    expect(container.read(chosenBranchProvider('burger-house')), 3);
    expect(tester.takeException(), isNull);
  });

  testWidgets('with one branch there is nothing to change', (tester) async {
    final container = featureContainer(api: FakeCustomerApi());
    await pumpFeature(tester, container, const StorefrontScreen(slug: 'burger-house'));
    await settle(tester);

    expect(find.byKey(BranchPickerKeys.card), findsOneWidget);
    expect(find.byKey(BranchPickerKeys.change), findsNothing);
    expect(tester.takeException(), isNull);
  });
}
