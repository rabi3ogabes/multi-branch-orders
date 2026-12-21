import 'package:core/core.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('a branch account reads as its brand and branch', () {
    final accounts = DemoAccounts.fromJson({
      'data': {
        'code': '123456',
        'accounts': [
          {
            'name': 'Faisal Al-Kuwari',
            'phone': '+97455000003',
            'role': 'branch_manager',
            'brand': 'Craft Kitchen',
            'branch': 'West Bay',
          },
        ],
      },
    });

    final account = accounts.accounts.single;
    expect(account.brand, 'Craft Kitchen');
    expect(account.branch, 'West Bay');
    expect(account.label, 'Craft Kitchen · West Bay');
  });
}
