import 'package:customer/src/cart/cart_controller.dart';
import 'package:customer/src/data/models.dart';
import 'package:customer/src/storefront/builder_rules.dart';
import 'package:customer/src/storefront/dish_builder.dart';
import 'package:customer/src/storefront/item_rules.dart';
import 'package:customer/src/storefront/item_sheet.dart';
import 'package:customer/src/storefront/storefront_screen.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_test/flutter_test.dart';

import 'feature_harness.dart';

Map<String, Object?> _layer(String name, double aspect) => {'url': 'https://cdn.test/builder/$name.png', 'aspect': aspect};

/// A burger the admin set to the visual builder: a bun that closes the
/// stack, optional cheese and a required sauce with nothing chosen yet.
Map<String, Object?> _burgerJson() => {
  'id': 30,
  'name': 'Build Your Burger',
  'description': 'Pick every layer.',
  'price': 3200,
  'is_available': true,
  'order_style': 'builder',
  'builder': {'scene': 'stack'},
  'option_groups': [
    {
      'id': 31, 'name': 'Bun', 'min': 1, 'max': 1, 'required': true,
      'options': [
        {'id': 311, 'name': 'Sesame', 'price_delta': 0, 'is_default': true, 'layer': _layer('bun-bottom', 0.18), 'layer_top': _layer('bun-top', 0.33)},
        {'id': 312, 'name': 'Brioche', 'price_delta': 300, 'layer': _layer('brioche-bottom', 0.18)},
      ],
    },
    {
      'id': 32, 'name': 'Cheese', 'min': 0, 'max': 2,
      'options': [
        {'id': 321, 'name': 'Cheddar', 'price_delta': 300, 'layer': _layer('cheddar', 0.08)},
        {'id': 322, 'name': 'Swiss', 'price_delta': 400},
      ],
    },
    {
      'id': 33, 'name': 'Sauce', 'min': 1, 'max': 1, 'required': true,
      'options': [
        {'id': 331, 'name': 'Ketchup', 'price_delta': 0, 'layer': _layer('ketchup', 0.05)},
        {'id': 332, 'name': 'Mayo', 'price_delta': 0, 'layer': _layer('mayo', 0.05)},
      ],
    },
  ],
};

MenuProduct _burger() => MenuProduct.fromJson(_burgerJson());

/// Collects layout errors with their full details (the widget at fault),
/// which `takeException` alone reduces to one line.
List<FlutterErrorDetails> _collectErrors() {
  final errors = <FlutterErrorDetails>[];
  final previous = FlutterError.onError;
  FlutterError.onError = errors.add;
  addTearDown(() => FlutterError.onError = previous);
  return errors;
}

void _expectNoErrors(List<FlutterErrorDetails> errors, FlutterExceptionHandler? previous) {
  FlutterError.onError = previous;
  expect(errors, isEmpty, reason: errors.map((e) => e.toString()).join('\n\n'));
}

Storefront _storeWithBuilder() {
  final json = storefrontJson();
  final menu = Map<String, Object?>.of(json['menu']! as Map<String, Object?>);
  menu['categories'] = [
    {'id': 3, 'name': 'Build your own', 'products': [_burgerJson()]},
    ...(menu['categories']! as List<Object?>),
  ];
  return Storefront.fromJson({...json, 'menu': menu});
}

void main() {
  group('menu model', () {
    test('reads the ordering style, the scene and each choice picture', () {
      final burger = _burger();
      final sesame = burger.optionById(311)!;

      expect(burger.isBuilder, isTrue);
      expect(burger.builderScene, BuilderScene.stack);
      expect(sesame.layer, const LayerArt(url: 'https://cdn.test/builder/bun-bottom.png', aspect: 0.18));
      expect(sesame.layerTop?.aspect, 0.33);
      expect(burger.optionById(322)!.layer, isNull);

      // The cart keeps menus as JSON: the builder survives the round trip.
      final again = MenuProduct.fromJson(burger.toJson());
      expect(again.builderScene, BuilderScene.stack);
      expect(again.optionById(311)!.layerTop, sesame.layerTop);
    });

    test('keeps the standard list for other products and unknown scenes', () {
      expect(MenuProduct.fromJson(const {'id': 1, 'name': 'Fries', 'price': 900}).isBuilder, isFalse);
      expect(
        MenuProduct.fromJson(const {'id': 1, 'name': 'Fries', 'price': 900, 'order_style': 'standard', 'builder': null}).builderScene,
        isNull,
      );
      // A builder product needs steps to build with.
      expect(MenuProduct.fromJson(const {'id': 1, 'name': 'Bowl', 'price': 900, 'order_style': 'builder'}).isBuilder, isFalse);
      expect(BuilderScene.parse('spaceship'), BuilderScene.board);
      expect(LayerArt.isSvgUrl('https://x.test/a/pepperoni.SVG?v=2'), isTrue);
    });
  });

  group('builder rules', () {
    test('layers go bottom up, step by step, with the bun crown closing the stack', () {
      final burger = _burger();
      var selection = OptionSelection.initial(burger);
      (selection, _) = selection.toggle(burger.optionGroups[1], burger.optionById(321)!);
      (selection, _) = selection.toggle(burger.optionGroups[1], burger.optionById(322)!);
      (selection, _) = selection.toggle(burger.optionGroups[2], burger.optionById(331)!);

      // Swiss has no picture: it is ordered, but adds nothing to the drawing.
      expect(layersFor(burger, selection).map((l) => l.key), ['o311', 'o321', 'o331', 't311']);
    });

    test('a stack sinks each layer into the one below', () {
      final layout = stackLayout([0.2, 0.1, 0.4]);

      expect(layout.layers[0], (bottom: 0.0, height: 0.2));
      expect(layout.layers[1].bottom, closeTo(0.2 - stackOverlap * 0.1, 1e-9));
      expect(layout.layers[2].bottom, closeTo(layout.layers[1].bottom + 0.1 - stackOverlap * 0.1, 1e-9));
      expect(layout.height, closeTo(layout.layers[2].bottom + 0.4, 1e-9));
      expect(stackLayout(const []).height, 0);
    });

    test('a one-choice step moves on once answered, a multi-choice step waits', () {
      final burger = _burger();
      final initial = OptionSelection.initial(burger);
      final (swapped, change) = initial.toggle(burger.optionGroups[0], burger.optionById(312)!);

      expect(stepAfterChoice(burger, swapped, 0, change), 1);
      final (cheese, cheeseChange) = swapped.toggle(burger.optionGroups[1], burger.optionById(321)!);
      expect(stepAfterChoice(burger, cheese, 1, cheeseChange), 1);
      // The last step has nowhere to go.
      final (sauced, sauceChange) = cheese.toggle(burger.optionGroups[2], burger.optionById(331)!);
      expect(stepAfterChoice(burger, sauced, 2, sauceChange), 2);
    });
  });

  testWidgets('a builder dish is built step by step and lands in the cart', (tester) async {
    final previous = FlutterError.onError;
    final errors = _collectErrors();
    final api = FakeCustomerApi()..storefronts = {'burger-house': _storeWithBuilder()};
    final container = featureContainer(api: api);
    await pumpFeature(tester, container, const StorefrontScreen(slug: 'burger-house'));
    await settle(tester);

    await tester.tap(find.byKey(StorefrontKeys.product(30)));
    await settle(tester);

    // The builder opens instead of the item sheet, with the default bun drawn.
    expect(find.byType(DishBuilder), findsOneWidget);
    expect(find.byKey(ItemSheetKeys.add), findsNothing);
    expect(find.byKey(DishBuilderKeys.layer('o311')), findsOneWidget);
    expect(find.byKey(DishBuilderKeys.layer('t311')), findsOneWidget);

    await tester.tap(find.byKey(DishBuilderKeys.step(32)));
    await settle(tester);
    await tester.tap(find.byKey(DishBuilderKeys.option(321)));
    await settle(tester);
    expect(find.byKey(DishBuilderKeys.layer('o321')), findsOneWidget);

    // The sauce is still missing: adding takes the customer to it instead.
    await tester.tap(find.byKey(DishBuilderKeys.add));
    await settle(tester);
    expect(container.read(cartControllerProvider).lines, isEmpty);
    expect(find.byKey(DishBuilderKeys.option(331)), findsOneWidget);

    await tester.tap(find.byKey(DishBuilderKeys.option(331)));
    await settle(tester);
    await tester.tap(find.byKey(DishBuilderKeys.add));
    await settle(tester);

    final cart = container.read(cartControllerProvider);
    expect(cart.lines, hasLength(1));
    expect(cart.lines.single.options.map((o) => o.id), [311, 321, 331]);
    expect(cart.subtotal, 3500);
    expect(find.byType(DishBuilder), findsNothing);
    _expectNoErrors(errors, previous);
    expect(tester.takeException(), isNull);
  });

  testWidgets('start over brings back the dish as the menu sets it', (tester) async {
    final previous = FlutterError.onError;
    final errors = _collectErrors();
    final api = FakeCustomerApi()..storefronts = {'burger-house': _storeWithBuilder()};
    final container = featureContainer(api: api);
    await pumpFeature(tester, container, const StorefrontScreen(slug: 'burger-house'));
    await settle(tester);
    await tester.tap(find.byKey(StorefrontKeys.product(30)));
    await settle(tester);

    await tester.tap(find.byKey(DishBuilderKeys.option(312)));
    await settle(tester);
    expect(find.byKey(DishBuilderKeys.layer('o312')), findsOneWidget);
    expect(find.byKey(DishBuilderKeys.layer('t311')), findsNothing);

    await tester.tap(find.byKey(DishBuilderKeys.reset));
    await settle(tester);
    expect(find.byKey(DishBuilderKeys.layer('o311')), findsOneWidget);
    expect(find.byKey(DishBuilderKeys.layer('o312')), findsNothing);
    _expectNoErrors(errors, previous);
    expect(tester.takeException(), isNull);
  });
}
