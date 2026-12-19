import 'dart:async';

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';
import '../shared/failure_text.dart';
import '../shared/url_opener.dart';
import 'notification_preferences_controller.dart';

/// Stable keys for tests.
abstract final class NotificationPreferencesKeys {
  static ValueKey<String> switchFor(NotificationSwitch key) =>
      ValueKey<String>('notifications.${key.name}');
  static const skeleton = ValueKey<String>('notifications.skeleton');
  static const error = ValueKey<String>('notifications.error');
  static const retry = ValueKey<String>('notifications.retry');
  static const optedOut = ValueKey<String>('notifications.opted_out');
  static const replyStart = ValueKey<String>('notifications.reply_start');
  static const chat = ValueKey<String>('notifications.chat');
}

/// What the customer types in WhatsApp to receive messages again.
const _whatsAppResumeWord = 'START';

/// The account's notification preferences: order updates (push, WhatsApp,
/// email) and offers (push, WhatsApp). Each switch flips at once and saves
/// in the background (it goes back, with a message, if saving fails). Also
/// explains a WhatsApp opt-out (STOP) and offers a chat with the business.
class NotificationPreferencesCard extends ConsumerWidget {
  const NotificationPreferencesCard({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final preferences = ref.watch(notificationPreferencesProvider);
    final value = preferences.value;

    final Widget content;
    if (value != null) {
      content = _Preferences(key: const ValueKey<String>('loaded'), prefs: value);
    } else if (preferences.hasError) {
      content = _LoadError(
        key: NotificationPreferencesKeys.error,
        error: preferences.error ?? const Object(),
        onRetry: () => ref.invalidate(notificationPreferencesProvider),
      );
    } else {
      content = const _PreferencesSkeleton(key: NotificationPreferencesKeys.skeleton);
    }

    // A Material, not a DecoratedBox: the switch rows are list tiles, and their ink
    // ripples paint on the nearest Material, so the card itself has to be one.
    final fresh = FreshStyle.of(context);
    return DecoratedBox(
      decoration: BoxDecoration(borderRadius: FreshStyle.cardRadius, boxShadow: fresh.cardShadow),
      child: Material(
      color: fresh.card,
      clipBehavior: Clip.antiAlias,
      shape: const RoundedRectangleBorder(borderRadius: FreshStyle.cardRadius),
      child: AnimatedSize(
        duration: AppMotion.base,
        curve: AppMotion.standard,
        alignment: AlignmentDirectional.topCenter,
        child: AnimatedSwitcher(
          duration: AppMotion.base,
          switchInCurve: AppMotion.standard,
          switchOutCurve: AppMotion.exit,
          child: content,
        ),
      ),
      ),
    );
  }
}

class _Preferences extends ConsumerWidget {
  const _Preferences({super.key, required this.prefs});

  final NotificationPreferences prefs;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final chat = prefs.whatsAppChatUri();
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (prefs.whatsAppOptedOut)
          _OptedOutNotice(resumeUri: prefs.whatsAppChatUri(text: _whatsAppResumeWord)),
        _GroupHeader(
          icon: Icons.receipt_long_rounded,
          title: 'customer.notifications.order_updates'.tr(),
          hint: 'customer.notifications.order_updates_hint'.tr(),
        ),
        for (final key in NotificationSwitch.orderUpdates) _SwitchRow(prefs: prefs, switchKey: key),
        const Divider(height: 1),
        _GroupHeader(
          icon: Icons.local_offer_rounded,
          title: 'customer.notifications.marketing'.tr(),
          hint: 'customer.notifications.marketing_hint'.tr(),
        ),
        for (final key in NotificationSwitch.marketing) _SwitchRow(prefs: prefs, switchKey: key),
        if (chat != null) ...[
          const Divider(height: 1),
          ListTile(
            key: NotificationPreferencesKeys.chat,
            minTileHeight: 64,
            leading: const _IconDisc(icon: Icons.forum_rounded),
            title: Text('customer.notifications.chat'.tr()),
            subtitle: Text('customer.notifications.chat_hint'.tr()),
            trailing: const Icon(Icons.open_in_new_rounded, size: 20),
            onTap: () => unawaited(_openExternal(context, ref, chat)),
          ),
        ],
        const SizedBox(height: AppSpace.xs),
      ],
    );
  }
}

/// A topic's icon, title and one-line explanation.
class _GroupHeader extends StatelessWidget {
  const _GroupHeader({required this.icon, required this.title, required this.hint});

  final IconData icon;
  final String title;
  final String hint;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Padding(
      padding: const EdgeInsetsDirectional.fromSTEB(
        AppSpace.lg,
        AppSpace.lg,
        AppSpace.lg,
        AppSpace.xs,
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          _IconDisc(icon: icon),
          const SizedBox(width: AppSpace.md),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(title, style: theme.textTheme.titleSmall),
                const SizedBox(height: AppSpace.xxs),
                Text(
                  hint,
                  style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _IconDisc extends StatelessWidget {
  const _IconDisc({required this.icon});

  final IconData icon;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return DecoratedBox(
      decoration: BoxDecoration(
        color: scheme.primary.withValues(alpha: 0.1),
        shape: BoxShape.circle,
      ),
      child: SizedBox.square(
        dimension: 40,
        child: Icon(icon, size: 20, color: scheme.primary),
      ),
    );
  }
}

/// One channel of a topic. Flips at once; the controller saves it.
class _SwitchRow extends ConsumerWidget {
  const _SwitchRow({required this.prefs, required this.switchKey});

  final NotificationPreferences prefs;
  final NotificationSwitch switchKey;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = AppTokens.of(context);
    final locked = prefs.locked(switchKey);
    return SwitchListTile(
      key: NotificationPreferencesKeys.switchFor(switchKey),
      value: prefs.showsOn(switchKey),
      onChanged: locked ? null : (on) => unawaited(_change(context, ref, on)),
      contentPadding: const EdgeInsetsDirectional.only(start: AppSpace.xl, end: AppSpace.sm),
      secondary: Icon(_iconOf(switchKey), color: tokens.textMuted),
      title: Text(_labelOf(switchKey).tr()),
      subtitle: locked ? Text('customer.notifications.whatsapp_paused'.tr()) : null,
    );
  }

  Future<void> _change(BuildContext context, WidgetRef ref, bool on) async {
    final messenger = ScaffoldMessenger.of(context);
    final controller = ref.read(notificationPreferencesProvider.notifier);
    unawaited(AppHaptics.tap());
    final failure = await controller.setChannel(switchKey, enabled: on);
    if (failure == null) return;
    unawaited(AppHaptics.error());
    messenger
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: Text('${'customer.notifications.save_failed'.tr()} ${failureText(failure)}'),
        ),
      );
  }

  static IconData _iconOf(NotificationSwitch key) => switch (key.channel) {
    'whatsapp' => Icons.chat_rounded,
    'email' => Icons.mail_outline_rounded,
    _ => Icons.notifications_none_rounded,
  };

  static String _labelOf(NotificationSwitch key) => switch (key.channel) {
    'whatsapp' => 'customer.notifications.whatsapp',
    'email' => 'customer.notifications.email',
    _ => 'customer.notifications.push',
  };
}

/// The customer replied STOP: say what that means and how to undo it.
class _OptedOutNotice extends ConsumerWidget {
  const _OptedOutNotice({required this.resumeUri});

  /// The chat with "START" typed in, or null without a business number.
  final Uri? resumeUri;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final uri = resumeUri;
    return Padding(
      padding: const EdgeInsetsDirectional.fromSTEB(AppSpace.lg, AppSpace.lg, AppSpace.lg, 0),
      child: DecoratedBox(
        key: NotificationPreferencesKeys.optedOut,
        decoration: BoxDecoration(color: tokens.warningSoft, borderRadius: FreshStyle.thumbRadius),
        child: Padding(
          padding: const EdgeInsets.all(AppSpace.md),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Semantics(
                liveRegion: true,
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Icon(Icons.pause_circle_rounded, color: tokens.warning),
                    const SizedBox(width: AppSpace.md),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'customer.notifications.opted_out_title'.tr(),
                            style: theme.textTheme.titleSmall,
                          ),
                          const SizedBox(height: AppSpace.xxs),
                          Text(
                            'customer.notifications.opted_out_body'.tr(),
                            style: theme.textTheme.bodyMedium,
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
              if (uri != null) ...[
                const SizedBox(height: AppSpace.md),
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: AppButton(
                    key: NotificationPreferencesKeys.replyStart,
                    label: 'customer.notifications.reply_start'.tr(),
                    icon: Icons.chat_rounded,
                    variant: AppButtonVariant.secondary,
                    onPressed: () => unawaited(_openExternal(context, ref, uri)),
                  ),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

/// Shimmering rows shaped like the loaded card.
class _PreferencesSkeleton extends StatelessWidget {
  const _PreferencesSkeleton({super.key});

  static const _header = Padding(
    padding: EdgeInsetsDirectional.fromSTEB(AppSpace.lg, AppSpace.lg, AppSpace.lg, AppSpace.sm),
    child: Row(
      children: [
        Skeleton(width: 40, height: 40, radius: AppRadius.md),
        SizedBox(width: AppSpace.md),
        Expanded(
          child: Align(
            alignment: AlignmentDirectional.centerStart,
            child: Skeleton.line(width: 150),
          ),
        ),
      ],
    ),
  );

  static const _row = Padding(
    padding: EdgeInsetsDirectional.fromSTEB(AppSpace.xl, AppSpace.md, AppSpace.lg, AppSpace.md),
    child: Row(
      children: [
        Skeleton.circle(size: 24),
        SizedBox(width: AppSpace.lg),
        Expanded(
          child: Align(
            alignment: AlignmentDirectional.centerStart,
            child: Skeleton.line(width: 120),
          ),
        ),
        SizedBox(width: AppSpace.lg),
        Skeleton(width: 44, height: 24, radius: AppRadius.pill),
      ],
    ),
  );

  @override
  Widget build(BuildContext context) {
    return const SkeletonScope(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [_header, _row, _row, _row, Divider(height: 1), _header, _row, _row],
      ),
    );
  }
}

class _LoadError extends StatelessWidget {
  const _LoadError({super.key, required this.error, required this.onRetry});

  final Object error;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Padding(
      padding: const EdgeInsets.all(AppSpace.lg),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Icon(Icons.cloud_off_rounded, color: tokens.danger),
              const SizedBox(width: AppSpace.md),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'customer.notifications.load_failed'.tr(),
                      style: theme.textTheme.titleSmall,
                    ),
                    const SizedBox(height: AppSpace.xxs),
                    Text(
                      failureText(error),
                      style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
                    ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: AppSpace.md),
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: AppButton(
              key: NotificationPreferencesKeys.retry,
              label: 'actions.retry'.tr(),
              icon: Icons.refresh_rounded,
              variant: AppButtonVariant.secondary,
              onPressed: onRetry,
            ),
          ),
        ],
      ),
    );
  }
}

/// Opens [uri] in WhatsApp (a new tab on the web). Says so when nothing
/// could open it.
Future<void> _openExternal(BuildContext context, WidgetRef ref, Uri uri) async {
  final messenger = ScaffoldMessenger.of(context);
  final open = ref.read(urlOpenerProvider);
  unawaited(AppHaptics.tap());
  var opened = false;
  try {
    opened = await open(uri);
  } on Object catch (error) {
    debugPrint('Notifications: could not open $uri: $error');
  }
  if (opened) return;
  messenger
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(content: Text('customer.notifications.open_failed'.tr())));
}
