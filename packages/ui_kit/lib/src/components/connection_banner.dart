import 'package:flutter/material.dart';

import '../theme/app_tokens.dart';
import '../tokens/app_dimens.dart';

enum ConnectionStatus { online, connecting, offline }

/// Places a slim status banner above [child] while the app is offline or
/// reconnecting, and slides it away when the connection is back. The
/// kitchen and drivers always know whether their taps reach the server.
class ConnectionBanner extends StatelessWidget {
  const ConnectionBanner({
    super.key,
    required this.status,
    required this.offlineMessage,
    required this.connectingMessage,
    required this.child,
  });

  final ConnectionStatus status;
  final String offlineMessage;
  final String connectingMessage;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    final theme = Theme.of(context);

    final (Color bg, Color fg, IconData icon, String text) = switch (status) {
      ConnectionStatus.offline => (
        tokens.danger,
        tokens.onDanger,
        Icons.cloud_off_rounded,
        offlineMessage,
      ),
      _ => (tokens.warning, tokens.onWarning, Icons.sync_rounded, connectingMessage),
    };

    return Column(
      children: [
        AnimatedSize(
          duration: AppMotion.base,
          curve: AppMotion.standard,
          alignment: AlignmentDirectional.topCenter,
          child: status == ConnectionStatus.online
              ? const SizedBox(width: double.infinity)
              : Semantics(
                  liveRegion: true,
                  child: Material(
                    color: bg,
                    child: SafeArea(
                      bottom: false,
                      child: Padding(
                        padding: const EdgeInsets.symmetric(
                          horizontal: AppSpace.lg,
                          vertical: AppSpace.sm,
                        ),
                        child: Row(
                          children: [
                            Icon(icon, size: 18, color: fg),
                            const SizedBox(width: AppSpace.sm),
                            Expanded(
                              child: Text(
                                text,
                                style: theme.textTheme.labelLarge?.copyWith(color: fg),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
                ),
        ),
        Expanded(
          child: MediaQuery.removePadding(
            context: context,
            removeTop: status != ConnectionStatus.online,
            child: child,
          ),
        ),
      ],
    );
  }
}
