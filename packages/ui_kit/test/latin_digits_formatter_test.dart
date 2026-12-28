import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ui_kit/ui_kit.dart';

void main() {
  test('Arabic and Persian digits become 0-9; the rest stays', () {
    expect(latinDigits('٠١٢٣٤٥٦٧٨٩'), '0123456789');
    expect(latinDigits('۰۱۲۳۴۵۶۷۸۹'), '0123456789');
    expect(latinDigits('+٩٧٤ 5555 فيلا'), '+974 5555 فيلا');
  });

  testWidgets('a digits-only field takes what an Arabic keyboard types', (tester) async {
    final controller = TextEditingController();
    addTearDown(controller.dispose);
    await tester.pumpWidget(
      MaterialApp(
        home: Material(
          child: TextField(
            controller: controller,
            inputFormatters: [const LatinDigitsFormatter(), FilteringTextInputFormatter.digitsOnly],
          ),
        ),
      ),
    );

    await tester.enterText(find.byType(TextField), '٥٥١٢٣٤');
    expect(controller.text, '551234');
    expect(controller.selection.baseOffset, 6);
  });
}
