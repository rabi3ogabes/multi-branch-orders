import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:restaurant/src/board/board_controller.dart';
import 'package:restaurant/src/shell/connection_status.dart';
import 'package:ui_kit/ui_kit.dart';

/// A board that only counts reloads.
class _CountingBoard extends BoardController {
  int refreshes = 0;

  @override
  BoardState build() => const BoardState();

  @override
  Future<void> refresh() async {
    refreshes++;
  }
}

void main() {
  ProviderContainer containerWith(ConnectionStatus status) {
    final container = ProviderContainer(
      overrides: [
        connectionStatusProvider.overrideWithValue(status),
        boardControllerProvider.overrideWith(_CountingBoard.new),
      ],
    );
    container.listen<void>(boardFallbackPollProvider, (previous, next) {});
    return container;
  }

  testWidgets('while the live feed reconnects, the board reloads every 15 seconds', (tester) async {
    final container = containerWith(ConnectionStatus.connecting);
    final board = container.read(boardControllerProvider.notifier) as _CountingBoard;

    await tester.pump(const Duration(seconds: 31));
    expect(board.refreshes, 2);
    // Disposed here, so the periodic timer is gone before the test ends.
    container.dispose();
  });

  testWidgets('with the live feed connected, only the safety poll runs', (tester) async {
    final container = containerWith(ConnectionStatus.online);
    final board = container.read(boardControllerProvider.notifier) as _CountingBoard;

    await tester.pump(const Duration(seconds: 31));
    expect(board.refreshes, 0);
    container.dispose();
  });
}
