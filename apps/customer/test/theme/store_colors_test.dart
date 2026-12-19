import 'package:customer/src/data/models.dart';
import 'package:customer/src/shared/brand_theme.dart';
import 'package:customer/src/theme/store_theme_controller.dart';
import 'package:flutter/painting.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('wears the everyday look HQ picked when no event is on', () {
    const everyday = StoreTheme(key: 'default', primary: '#0F6E6E', accent: '#E3B04B');
    final colors = storeColors(everyday);
    expect(colors.primary, const Color(0xFF0F6E6E));
    expect(colors.secondary, const Color(0xFFE3B04B));
  });

  test('keeps Sufra maroon and gold until the look loads', () {
    expect(storeColors(null), customerColors);
  });
}
