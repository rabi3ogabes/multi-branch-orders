import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/data/models.dart';
import 'package:restaurant/src/manager/manager_logic.dart';

Kpis _kpis({int orders = 42, double? avgPrep = 13.4, double? lateShare = 7.94, double? rating}) => Kpis(
  date: '2026-12-16',
  currency: 'SAR',
  orders: orders,
  avgPrepMin: avgPrep,
  latePercent: lateShare,
  rating: rating,
);

Order _order(String code) => Order.fromJson({'id': code.hashCode, 'code': code, 'status': 'delivered'});

OrderHistoryPage _page(List<String> codes, {required int page, required int lastPage}) =>
    OrderHistoryPage(
      orders: [for (final code in codes) _order(code)],
      meta: PageMeta(currentPage: page, lastPage: lastPage, total: 60),
    );

void main() {
  group('KPI formatting', () {
    test('late % keeps one decimal and drops a trailing zero', () {
      expect(latePercentValue(_kpis()), '7.9');
      expect(latePercentValue(_kpis(lateShare: 12.0)), '12');
      expect(latePercentValue(_kpis(lateShare: 0.0)), '0');
    });

    test('late % has no value on a day without orders or data', () {
      expect(latePercentValue(_kpis(orders: 0, lateShare: 0.0)), isNull);
      expect(latePercentValue(_kpis(lateShare: null)), isNull);
    });

    test('average prep treats the API 0.0 as no data', () {
      expect(avgPrepValue(_kpis()), '13.4');
      expect(avgPrepValue(_kpis(avgPrep: 0.0)), isNull);
      expect(avgPrepValue(_kpis(avgPrep: null)), isNull);
      expect(avgPrepValue(_kpis(avgPrep: 9.96)), '10');
    });

    test('rating is empty until ratings exist', () {
      expect(ratingValue(_kpis()), isNull);
      expect(ratingValue(_kpis(rating: 4.56)), '4.6');
      expect(kNoValue, '—');
    });

    test('Kpis parses the doubles the backend sends', () {
      final kpis = Kpis.fromJson({
        'date': '2026-12-16',
        'orders': 0,
        'avg_prep_min': 0.0,
        'late_percent': 0.0,
        'rating': null,
        'currency': 'SAR',
      });
      expect(avgPrepValue(kpis), isNull);
      expect(latePercentValue(kpis), isNull);
      expect(ratingValue(kpis), isNull);
    });
  });

  group('normalizeByHour', () {
    test('fills missing hours between the first and the last with zeros', () {
      final hours = normalizeByHour(const [
        KpiHour(hour: 15, orders: 2, revenue: 9000),
        KpiHour(hour: 12, orders: 6, revenue: 26100),
      ]);
      expect(hours.map((h) => h.hour), [12, 13, 14, 15]);
      expect(hours.map((h) => h.orders), [6, 0, 0, 2]);
      expect(hours[1].revenue, 0);
    });

    test('sums duplicates and drops impossible hours', () {
      final hours = normalizeByHour(const [
        KpiHour(hour: 9, orders: 1),
        KpiHour(hour: 9, orders: 2),
        KpiHour(hour: 24, orders: 5),
      ]);
      expect(hours.single.orders, 3);
    });

    test('is empty without data', () {
      expect(normalizeByHour(const []), isEmpty);
    });

    test('finds the busiest hour', () {
      final hours = normalizeByHour(const [
        KpiHour(hour: 12, orders: 6),
        KpiHour(hour: 13, orders: 9),
      ]);
      expect(peakHour(hours)?.hour, 13);
      expect(peakHour(const [KpiHour(hour: 1)]), isNull);
      expect(hourLabel(9), '09:00');
    });
  });

  group('history paging', () {
    final range = HistoryRange.lastWeek(DateTime(2026, 12, 16, 18));

    test('the default range is the last 7 days', () {
      expect(range.from, DateTime(2026, 12, 10));
      expect(range.to, DateTime(2026, 12, 16));
      expect(range.days, 7);
    });

    test('page 1 replaces, later pages append without duplicates', () {
      var state = HistoryState(range: range, isLoading: true);
      state = state.withPage(_page(['A', 'B', 'C'], page: 1, lastPage: 3), pageNumber: 1);
      expect(state.orders.map((o) => o.code), ['A', 'B', 'C']);
      expect(state.hasMore, isTrue);
      expect(state.isLoading, isFalse);

      // A new order shifted the pages: C comes again on page 2.
      state = state.withPage(_page(['C', 'D', 'E'], page: 2, lastPage: 3), pageNumber: 2);
      expect(state.orders.map((o) => o.code), ['A', 'B', 'C', 'D', 'E']);
      expect(state.page, 2);

      state = state.withPage(_page(['F'], page: 3, lastPage: 3), pageNumber: 3);
      expect(state.orders, hasLength(6));
      expect(state.hasMore, isFalse);
      expect(state.total, 60);

      state = state.withPage(_page(['Z'], page: 1, lastPage: 1), pageNumber: 1);
      expect(state.orders.map((o) => o.code), ['Z']);
    });

    test('changing a filter starts over', () {
      final loaded = HistoryState(
        range: range,
      ).withPage(_page(['A'], page: 1, lastPage: 2), pageNumber: 1);
      final restarted = loaded.restart(status: HistoryFilter.cancelled);
      expect(restarted.orders, isEmpty);
      expect(restarted.isLoading, isTrue);
      expect(restarted.status, HistoryFilter.cancelled);
      expect(restarted.range, range);
    });

    test('mergeHistory keeps the first copy of each order', () {
      final merged = mergeHistory([_order('A')], [_order('A'), _order('B'), _order('B')]);
      expect(merged.map((o) => o.code), ['A', 'B']);
    });

    test('ranges are ordered and capped at 92 days', () {
      final ok = HistoryRange.clamp(DateTime(2026, 12, 16), DateTime(2026, 12, 1));
      expect(ok.wasClamped, isFalse);
      expect(ok.range.from, DateTime(2026, 12, 1));
      expect(ok.range.days, 16);

      final long = HistoryRange.clamp(DateTime(2026, 1, 1), DateTime(2026, 12, 16));
      expect(long.wasClamped, isTrue);
      expect(long.range.days, kMaxHistoryDays);
      expect(long.range.to, DateTime(2026, 12, 16));
    });
  });

  group('order type labels', () {
    test('drive-thru has its own label; an unknown type reads as pickup', () {
      expect(orderTypeLabelKey(OrderType.delivery), 'restaurant.manager.type_delivery');
      expect(orderTypeLabelKey(OrderType.pickup), 'restaurant.manager.type_pickup');
      expect(orderTypeLabelKey(OrderType.driveThru), 'restaurant.manager.type_drive_thru');
      expect(orderTypeLabelKey(OrderType.unknown), 'restaurant.manager.type_pickup');
    });
  });
}
