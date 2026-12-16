import 'dart:async';

import 'package:core/core.dart';
import 'package:restaurant/src/data/models.dart';
import 'package:restaurant/src/offline/action_runner.dart';
import 'package:restaurant/src/stock/stock_controller.dart';

const fixtureBrand = BranchBrand(id: 1, name: 'Burger House', primaryColor: '#C8102E');

const fixtureBranch = StaffBranch(
  id: 3,
  name: 'Olaya',
  brand: fixtureBrand,
  status: BranchStatus.open,
  role: StaffRole.branchStaff,
);

/// When the "until tomorrow" items come back in the fixtures.
final fixtureTomorrow = DateTime.utc(2026, 12, 17, 7);

/// An Arabic menu with tashkeel, a sold-out option and a sold-out product.
StockMenu arabicMenu() => StockMenu.fromJson({
  'categories': [
    {
      'id': 1,
      'name': 'برجر',
      'products': [
        {
          'id': 10,
          'name': 'برجر كلاسيك',
          'image_url': null,
          'is_available': true,
          'out_of_stock_until': null,
          'option_groups': [
            {
              'id': 5,
              'name': 'إضافات',
              'options': [
                {'id': 51, 'name': 'جُبْنَة', 'is_available': true},
                {'id': 52, 'name': 'بصل مقرمش', 'is_available': false},
              ],
            },
          ],
        },
        {
          'id': 11,
          'name': 'دجاج مقرمش',
          'is_available': false,
          'out_of_stock_until': '2026-12-17T07:00:00Z',
        },
      ],
    },
    {
      'id': 2,
      'name': 'مشروبات',
      'products': [
        {'id': 20, 'name': 'Iced Latte', 'is_available': true},
      ],
    },
  ],
});

StockProduct productIn(StockMenu menu, int id) =>
    menu.categories.expand((c) => c.products).firstWhere((p) => p.id == id);

StockOption optionIn(StockMenu menu, int id) => menu.categories
    .expand((c) => c.products)
    .expand((p) => p.optionGroups)
    .expand((g) => g.options)
    .firstWhere((o) => o.id == id);

typedef StockCall = ({StockItemType type, int id, bool available, StockUntil until});

/// A [StockGateway] the test drives. With [autoRespond] every toggle succeeds
/// at once; otherwise each one waits in [replies] until the test completes it.
class FakeStockGateway implements StockGateway {
  FakeStockGateway(this.menu, {this.autoRespond = false});

  StockMenu menu;
  final bool autoRespond;
  Result<StockMenu>? nextLoad;
  int loads = 0;
  final List<StockCall> calls = [];
  final List<Completer<ActionOutcome<StockToggleResult>>> replies = [];

  @override
  Future<Result<StockMenu>> load(int branchId) async {
    loads++;
    return nextLoad ?? Success<StockMenu>(menu);
  }

  @override
  Future<ActionOutcome<StockToggleResult>> setStock(
    int branchId, {
    required StockItemType type,
    required int id,
    required bool available,
    required StockUntil until,
  }) {
    calls.add((type: type, id: id, available: available, until: until));
    if (autoRespond) {
      return Future.value(
        ActionDone<StockToggleResult>(
          StockToggleResult(
            type: type,
            id: id,
            isAvailable: available,
            outOfStockUntil: available || until == StockUntil.manual ? null : fixtureTomorrow,
          ),
        ),
      );
    }
    final reply = Completer<ActionOutcome<StockToggleResult>>();
    replies.add(reply);
    return reply.future;
  }
}
