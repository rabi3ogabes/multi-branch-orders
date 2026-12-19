import 'package:customer/src/data/models.dart';
import 'package:customer/src/foodcourt/foodcourt_screen.dart';
import 'package:customer/src/foodcourt/store_intro.dart';
import 'package:flutter_test/flutter_test.dart';

import '../storefront/feature_harness.dart';

void main() {
  testWidgets('asks for a location first', (tester) async {
    final api = FakeCustomerApi();
    final container = featureContainer(api: api);
    await pumpFeature(tester, container, const FoodCourtScreen());
    await settle(tester);

    expect(find.byKey(FoodCourtKeys.detect), findsOneWidget);
    expect(find.byKey(FoodCourtKeys.pick), findsOneWidget);
    expect(api.calls, isNot(contains('foodCourt')));
    expect(tester.takeException(), isNull);
  });

  for (final width in [360.0, 1280.0]) {
    testWidgets('the landing shows every restaurant and how it works at $width', (tester) async {
      final api = FakeCustomerApi()
        ..brandList = [
          BrandSummary.fromJson(brandJson()),
          BrandSummary.fromJson(brandJson(slug: 'pizza-lab', name: 'Pizza Lab')),
        ];
      final container = featureContainer(api: api);
      await pumpFeature(tester, container, const FoodCourtScreen(), width: width);
      await settle(tester, frames: 10);

      expect(find.text("Doha's favourite kitchens, delivered"), findsOneWidget);
      expect(find.byKey(FoodCourtKeys.detect), findsOneWidget);
      expect(find.byKey(FoodCourtKeys.landingBrand('burger-house')), findsOneWidget);
      expect(find.byKey(FoodCourtKeys.landingBrand('pizza-lab')), findsOneWidget);
      expect(find.text('2 restaurants'), findsOneWidget);
      expect(find.byKey(FoodCourtKeys.howItWorks), findsOneWidget);
      expect(find.text('Track it to your door'), findsOneWidget);
      expect(api.calls, isNot(contains('foodCourt')));
      expect(tester.takeException(), isNull);
    });
  }

  for (final width in [360.0, 1280.0]) {
    testWidgets('lists brands for the saved point at $width', (tester) async {
      final api = FakeCustomerApi()
        ..foodCourtEntries = [
          FoodCourtEntry.fromJson(foodCourtEntryJson()),
          FoodCourtEntry.fromJson(foodCourtEntryJson(slug: 'pizza-lab', name: 'Pizza Lab', open: false)),
        ];
      final container = featureContainer(api: api);
      await tester.runAsync(() => placeCustomer(container));
      final router = await pumpFeature(tester, container, const FoodCourtScreen(), width: width);
      await settle(tester, frames: 10);

      expect(find.byKey(FoodCourtKeys.brand('burger-house')), findsOneWidget);
      expect(find.byKey(FoodCourtKeys.brand('pizza-lab')), findsOneWidget);
      expect(find.byKey(FoodCourtKeys.change), findsOneWidget);
      expect(tester.takeException(), isNull);

      await tester.tap(find.byKey(FoodCourtKeys.brand('burger-house')));
      await settle(tester);
      expect(locationOf(router), '/b/burger-house');
    });
  }

  test('quick filters keep only the restaurants that pass all of them', () {
    final open = FoodCourtEntry.fromJson(foodCourtEntryJson());
    final closed = FoodCourtEntry.fromJson(foodCourtEntryJson(slug: 'pizza-lab', open: false));
    final all = [open, closed];
    expect(filterEntries(all, {}), all);
    expect(filterEntries(all, {HomeFilter.open}), [open]);
    expect(filterEntries(all, {HomeFilter.fast}), all); // 28 min each
    expect(filterEntries(all, {HomeFilter.freeDelivery}), isEmpty); // QAR 9 fee
    expect(filterEntries(all, {HomeFilter.offers}, offerSlugs: {'pizza-lab'}), [closed]);
    expect(filterEntries(all, {HomeFilter.offers, HomeFilter.open}, offerForAll: true), [open]);
  });

  group('sorting and search', () {
    FoodCourtEntry entry(String slug, {int eta = 28, int fee = 900, double km = 2.4, double? stars, int count = 0, bool open = true}) =>
        FoodCourtEntry.fromJson(
          foodCourtEntryJson(
            slug: slug,
            name: slug,
            eta: eta,
            fee: fee,
            distance: km,
            open: open,
            rating: stars == null ? null : {'average': stars, 'count': count},
          ),
        );
    final quick = entry('quick', eta: 15, fee: 900, km: 5, stars: 4.2, count: 40);
    final cheap = entry('cheap', eta: 40, fee: 0, km: 1, stars: 4.8, count: 3);
    final fresh = entry('fresh', eta: 25, fee: 500, km: 3);
    final shut = entry('shut', eta: 5, fee: 0, km: 0.5, stars: 5, count: 900, open: false);
    final all = [quick, cheap, fresh, shut];

    test('each sort keeps closed restaurants last', () {
      List<String> slugs(HomeSort s) => [for (final e in sortEntries(all, s)) e.brand.slug];
      expect(slugs(HomeSort.recommended), ['quick', 'cheap', 'fresh', 'shut']);
      expect(slugs(HomeSort.fastest), ['quick', 'fresh', 'cheap', 'shut']);
      expect(slugs(HomeSort.topRated), ['cheap', 'quick', 'fresh', 'shut']);
      expect(slugs(HomeSort.nearest), ['cheap', 'fresh', 'quick', 'shut']);
      expect(slugs(HomeSort.lowestFee), ['cheap', 'fresh', 'quick', 'shut']);
    });

    test('Rating 4.0+ leaves out new restaurants', () {
      expect(filterEntries(all, {HomeFilter.rated}).map((e) => e.brand.slug), ['quick', 'cheap', 'shut']);
    });

    test('search matches the name, every word', () {
      expect(searchEntries(all, '  '), all);
      expect(searchEntries(all, 'QUICK').map((e) => e.brand.slug), ['quick']);
      expect(searchEntries(all, 'quick cheap'), isEmpty);
    });

    test('rating counts round the way delivery apps do', () {
      expect(ratingCountLabel(12), '12');
      expect(ratingCountLabel(1500), '1k+');
      expect(ratingCountLabel(12000), '12k+');
    });
  });

  testWidgets('rows show the rating, or New, and the sort sheet reorders them', (tester) async {
    final api = FakeCustomerApi()
      ..foodCourtEntries = [
        FoodCourtEntry.fromJson(foodCourtEntryJson()),
        FoodCourtEntry.fromJson(
          foodCourtEntryJson(slug: 'pizza-lab', name: 'Pizza Lab', eta: 40, rating: {'average': 4.7, 'count': 1200}),
        ),
      ];
    final container = featureContainer(api: api);
    await tester.runAsync(() => placeCustomer(container));
    await pumpFeature(tester, container, const FoodCourtScreen(), width: 360);
    await settle(tester, frames: 10);

    expect(find.text('4.7'), findsOneWidget);
    expect(find.text(' (1k+)'), findsOneWidget);
    expect(find.text('New'), findsOneWidget);
    double top(String slug) => tester.getTopLeft(find.byKey(FoodCourtKeys.brand(slug))).dy;
    expect(top('burger-house'), lessThan(top('pizza-lab')));

    await tester.tap(find.byKey(FoodCourtKeys.sort));
    await settle(tester);
    await tester.tap(find.byKey(FoodCourtKeys.sortOption(HomeSort.topRated)));
    await settle(tester);
    expect(top('pizza-lab'), lessThan(top('burger-house')));
    expect(find.text('Top rated'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('a filter with no match offers to clear it', (tester) async {
    final api = FakeCustomerApi();
    final container = featureContainer(api: api);
    await tester.runAsync(() => placeCustomer(container));
    await pumpFeature(tester, container, const FoodCourtScreen(), width: 360);
    await settle(tester, frames: 10);

    expect(find.byKey(FoodCourtKeys.brand('burger-house')), findsOneWidget);
    // The chips scroll sideways on a phone; bring this one into view first.
    await tester.ensureVisible(find.byKey(FoodCourtKeys.filter(HomeFilter.freeDelivery)));
    await tester.pump();
    await tester.tap(find.byKey(FoodCourtKeys.filter(HomeFilter.freeDelivery)));
    await settle(tester);
    expect(find.byKey(FoodCourtKeys.noMatch), findsOneWidget);
    expect(find.byKey(FoodCourtKeys.brand('burger-house')), findsNothing);

    await tester.tap(find.text('Clear filters'));
    await settle(tester);
    expect(find.byKey(FoodCourtKeys.brand('burger-house')), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('an uncovered point shows the empty state', (tester) async {
    final api = FakeCustomerApi()..foodCourtEntries = const [];
    final container = featureContainer(api: api);
    await tester.runAsync(() => placeCustomer(container));
    await pumpFeature(tester, container, const FoodCourtScreen());
    await settle(tester);
    expect(find.byKey(FoodCourtKeys.empty), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('a live event shows its banner and offers on the home, even on a narrow phone', (tester) async {
    final api = FakeCustomerApi()
      ..themeResult = const StoreTheme(
        key: 'national_day-1',
        primary: '#8A1538',
        accent: '#FFFFFF',
        headline: 'Happy National Day, Qatar',
        icon: 'national_day',
      )
      ..offerList = [
        StoreOffer.fromJson({'code': 'WELCOME20', 'headline': '20% off your first order', 'type': 'percent', 'value': 20}),
      ];
    final container = featureContainer(api: api);
    await tester.runAsync(() => placeCustomer(container));
    await pumpFeature(tester, container, const FoodCourtScreen(), width: 360);
    await settle(tester, frames: 10);

    expect(find.byKey(StoreIntroKeys.event), findsOneWidget);
    expect(find.text('Happy National Day, Qatar'), findsOneWidget);
    expect(find.byKey(StoreIntroKeys.offer('WELCOME20')), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('outside events there is no banner', (tester) async {
    final api = FakeCustomerApi();
    final container = featureContainer(api: api);
    await tester.runAsync(() => placeCustomer(container));
    await pumpFeature(tester, container, const FoodCourtScreen());
    await settle(tester, frames: 10);

    expect(find.byKey(StoreIntroKeys.intro), findsOneWidget);
    expect(find.byKey(StoreIntroKeys.event), findsNothing);
  });

  test('popular near you keeps open, well-rated restaurants, best first', () {
    FoodCourtEntry entry(String slug, {double? stars, int count = 0, bool open = true}) => FoodCourtEntry.fromJson(
      foodCourtEntryJson(
        slug: slug,
        name: slug,
        open: open,
        rating: stars == null ? null : {'average': stars, 'count': count},
      ),
    );
    final entries = [
      entry('fine', stars: 4.2, count: 40),
      entry('best', stars: 4.8, count: 3),
      entry('loved', stars: 4.8, count: 900),
      entry('meh', stars: 3.6, count: 50),
      entry('new'),
      entry('shut', stars: 5, count: 900, open: false),
    ];
    expect([for (final e in popularEntries(entries)) e.brand.slug], ['loved', 'best', 'fine']);
    expect(popularEntries(entries, limit: 1), hasLength(1));
  });

  testWidgets('the home greets a guest with a sign-in button and shows popular kitchens', (tester) async {
    final api = FakeCustomerApi()
      ..foodCourtEntries = [
        FoodCourtEntry.fromJson(foodCourtEntryJson(rating: {'average': 4.5, 'count': 80})),
        FoodCourtEntry.fromJson(
          foodCourtEntryJson(slug: 'pizza-lab', name: 'Pizza Lab', rating: {'average': 4.7, 'count': 1200}),
        ),
      ];
    final container = featureContainer(api: api);
    await tester.runAsync(() => placeCustomer(container));
    final router = await pumpFeature(tester, container, const FoodCourtScreen(), width: 360);
    await settle(tester, frames: 10);

    expect(find.textContaining('hungry?'), findsOneWidget);
    expect(find.byKey(FoodCourtKeys.avatar), findsOneWidget);
    expect(find.byTooltip('Sign in'), findsWidgets);
    expect(find.byKey(FoodCourtKeys.popularRow), findsOneWidget);
    expect(find.byKey(FoodCourtKeys.popular('pizza-lab')), findsOneWidget);
    expect(find.byKey(FoodCourtKeys.popular('burger-house')), findsOneWidget);
    // The best rated comes first.
    expect(
      tester.getTopLeft(find.byKey(FoodCourtKeys.popular('pizza-lab'))).dx,
      lessThan(tester.getTopLeft(find.byKey(FoodCourtKeys.popular('burger-house'))).dx),
    );
    expect(tester.takeException(), isNull);

    await tester.tap(find.byKey(FoodCourtKeys.popular('pizza-lab')));
    await settle(tester);
    expect(locationOf(router), '/b/pizza-lab');
  });

  testWidgets('a signed-in customer sees their initials, and the filter button opens the sort', (tester) async {
    final container = featureContainer(api: FakeCustomerApi(), session: signedInSession());
    await tester.runAsync(() => placeCustomer(container));
    await pumpFeature(tester, container, const FoodCourtScreen(), width: 360);
    await settle(tester, frames: 10);

    expect(find.descendant(of: find.byKey(FoodCourtKeys.avatar), matching: find.text('N')), findsOneWidget);

    await tester.tap(find.byKey(FoodCourtKeys.filters));
    await settle(tester);
    expect(find.byKey(FoodCourtKeys.sortOption(HomeSort.fastest)), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
