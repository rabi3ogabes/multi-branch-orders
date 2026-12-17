import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/controls/branch_controls.dart';
import 'package:restaurant/src/controls/branch_controls_sheet.dart';
import 'package:restaurant/src/data/models.dart';
import 'package:ui_kit/ui_kit.dart';

const _brand = BranchBrand(id: 1, name: 'Burger House');

StaffBranch _branch({
  StaffRole role = StaffRole.branchStaff,
  BranchStatus status = BranchStatus.open,
  int busyExtraMinutes = 0,
}) => StaffBranch(
  id: 3,
  name: 'Olaya',
  brand: _brand,
  status: status,
  role: role,
  busyExtraMinutes: busyExtraMinutes,
);

void main() {
  group('availableControls', () {
    test('staff get busy, pause and back to normal, but never close today', () {
      expect(availableControls(isManager: false), [
        BranchControl.busy,
        BranchControl.pause,
        BranchControl.open,
      ]);
    });

    test('managers also get close today', () {
      expect(availableControls(isManager: true), contains(BranchControl.closeToday));
      expect(availableControls(isManager: true), hasLength(BranchControl.values.length));
    });

    test('every role above branch staff counts as a manager', () {
      for (final role in [StaffRole.branchManager, StaffRole.brandManager, StaffRole.companyAdmin]) {
        expect(
          availableControls(isManager: _branch(role: role).isManager),
          contains(BranchControl.closeToday),
          reason: role.wire,
        );
      }
      expect(_branch().isManager, isFalse);
    });
  });

  group('isControlActive', () {
    test('marks the busy minutes in use', () {
      final busy = _branch(status: BranchStatus.busy, busyExtraMinutes: 20);
      expect(isControlActive(busy, BranchControl.busy, minutes: 20), isTrue);
      expect(isControlActive(busy, BranchControl.busy, minutes: 10), isFalse);
      expect(isControlActive(busy, BranchControl.open), isFalse);
      expect(isControlActive(_branch(), BranchControl.open), isTrue);
      expect(
        isControlActive(_branch(status: BranchStatus.closed), BranchControl.closeToday),
        isTrue,
      );
    });
  });

  group('BranchControlsPanel', () {
    setUp(() => AppHaptics.enabled = false);
    tearDown(() => AppHaptics.enabled = true);

    Future<List<(BranchControl, int?)>> pumpPanel(
      WidgetTester tester, {
      required StaffBranch branch,
      bool online = true,
    }) async {
      final actions = <(BranchControl, int?)>[];
      await tester.pumpWidget(
        MaterialApp(
          theme: AppTheme.dark(BrandColors.company, useGoogleFonts: false),
          home: Scaffold(
            body: SingleChildScrollView(
              child: BranchControlsPanel(
                branch: branch,
                isManager: branch.isManager,
                online: online,
                onAction: (control, minutes) => actions.add((control, minutes)),
              ),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
      return actions;
    }

    testWidgets('hides close today from branch staff', (tester) async {
      await pumpPanel(tester, branch: _branch());
      expect(find.byKey(const ValueKey('control-close_today')), findsNothing);
      expect(find.byKey(const ValueKey('control-busy-20')), findsOneWidget);
      expect(find.byKey(const ValueKey('control-pause-60')), findsOneWidget);
    });

    testWidgets('shows close today to managers', (tester) async {
      await pumpPanel(tester, branch: _branch(role: StaffRole.branchManager));
      expect(find.byKey(const ValueKey('control-close_today')), findsOneWidget);
    });

    testWidgets('sends the picked busy minutes', (tester) async {
      final actions = await pumpPanel(tester, branch: _branch());
      await tester.tap(find.byKey(const ValueKey('control-busy-30')));
      await tester.pump();
      expect(actions, [(BranchControl.busy, 30)]);
    });

    testWidgets('offline, nothing can be sent', (tester) async {
      final actions = await pumpPanel(
        tester,
        branch: _branch(status: BranchStatus.busy, busyExtraMinutes: 10),
        online: false,
      );
      expect(find.byKey(const ValueKey('control-offline')), findsOneWidget);
      await tester.tap(find.byKey(const ValueKey('control-pause-15')));
      await tester.ensureVisible(find.byKey(const ValueKey('control-open')));
      await tester.tap(find.byKey(const ValueKey('control-open')));
      await tester.pump();
      expect(actions, isEmpty);
    });
  });
}
