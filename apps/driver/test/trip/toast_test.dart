import 'package:driver/src/trip/toast.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

/// A screen with a button that shows [message] through [notifierFor].
Widget _screen({required String message, bool accessible = false}) {
  return MaterialApp(
    home: MediaQuery(
      data: MediaQueryData(accessibleNavigation: accessible),
      child: Scaffold(
        body: Builder(
          builder: (context) => TextButton(
            onPressed: () => notifierFor(context)(message),
            child: const Text('show'),
          ),
        ),
      ),
    ),
  );
}

void main() {
  testWidgets('a message goes away after 5 seconds', (tester) async {
    await tester.pumpWidget(_screen(message: 'Too far'));
    await tester.tap(find.text('show'));
    await tester.pumpAndSettle();
    expect(find.text('Too far'), findsOneWidget);

    await tester.pump(const Duration(seconds: 4));
    expect(find.text('Too far'), findsOneWidget);

    await tester.pump(const Duration(milliseconds: 1500));
    await tester.pumpAndSettle();
    expect(find.text('Too far'), findsNothing);
  });

  testWidgets('it goes away even where accessibility keeps snackbars up', (tester) async {
    await tester.pumpWidget(_screen(message: 'Too far', accessible: true));
    await tester.tap(find.text('show'));
    await tester.pumpAndSettle();
    expect(find.text('Too far'), findsOneWidget);

    await tester.pump(toastDuration + const Duration(seconds: 1));
    await tester.pumpAndSettle();
    expect(find.text('Too far'), findsNothing);
  });

  testWidgets('a newer message keeps its own 5 seconds', (tester) async {
    late BuildContext screen;
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: Builder(
            builder: (context) {
              screen = context;
              return const SizedBox.shrink();
            },
          ),
        ),
      ),
    );
    final notify = notifierFor(screen);

    notify('First');
    await tester.pumpAndSettle();
    await tester.pump(const Duration(seconds: 3));
    notify('Second');
    await tester.pumpAndSettle();

    // The first one's 5 seconds would end here: the second stays.
    await tester.pump(const Duration(seconds: 2));
    await tester.pumpAndSettle();
    expect(find.text('Second'), findsOneWidget);

    await tester.pump(const Duration(seconds: 4));
    await tester.pumpAndSettle();
    expect(find.text('Second'), findsNothing);
  });
}
