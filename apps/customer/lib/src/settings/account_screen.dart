import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../location/location_picker_sheet.dart';
import '../push/web_push.dart';
import '../session/session_controller.dart';
import '../shared/brand_theme.dart';
import '../shared/failure_text.dart';
import '../shared/ltr.dart';
import '../shell/app_routes.dart';
import 'app_settings.dart';
import 'notification_preferences_card.dart';

/// Profile, saved addresses, notifications, language, appearance and
/// sign-out. The shell shows a sign-in prompt to guests instead.
class AccountScreen extends ConsumerWidget {
  const AccountScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final me = ref.watch(meProvider);
    final user = me.value ?? ref.watch(sessionControllerProvider).user;

    return ListView(
      padding: const EdgeInsets.symmetric(vertical: AppSpace.xl),
      children: [
        ContentFrame(
          maxWidth: 720,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text('customer.account.title'.tr(), style: theme.textTheme.headlineMedium),
              const SizedBox(height: AppSpace.lg),
              _ProfileCard(user: user, loading: me.isLoading && user == null),
              const SizedBox(height: AppSpace.lg),
              const _Shortcuts(),
              const SizedBox(height: AppSpace.xl),
              _SectionTitle('customer.account.addresses'.tr()),
              const _AddressesCard(),
              const SizedBox(height: AppSpace.xl),
              _SectionTitle('customer.notifications.title'.tr()),
              const NotificationPreferencesCard(),
              const _BrowserPushRow(),
              const SizedBox(height: AppSpace.xl),
              _SectionTitle('customer.account.preferences'.tr()),
              const _PreferencesCard(),
              const SizedBox(height: AppSpace.xl),
              AppButton(
                label: 'customer.shell.sign_out'.tr(),
                icon: Icons.logout_rounded,
                variant: AppButtonVariant.secondary,
                expand: true,
                onPressed: () => unawaited(_signOut(context, ref)),
              ),
              const SizedBox(height: AppSpace.sm),
              Center(
                child: TextButton.icon(
                  style: TextButton.styleFrom(foregroundColor: theme.colorScheme.error),
                  icon: const Icon(Icons.person_remove_outlined),
                  label: Text('customer.account.delete_account'.tr()),
                  onPressed: () => unawaited(_deleteAccount(context, ref)),
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }

  /// Asks once, then deletes the account (App Store and Google Play rule)
  /// and signs out. An order still in progress is refused with a message.
  static Future<void> _deleteAccount(BuildContext context, WidgetRef ref) async {
    final messenger = ScaffoldMessenger.of(context);
    final router = GoRouter.of(context);
    final api = ref.read(customerApiProvider);
    final session = ref.read(sessionControllerProvider.notifier);
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) {
        final colors = Theme.of(dialogContext).colorScheme;
        return AlertDialog(
          icon: Icon(Icons.person_remove_outlined, color: colors.error),
          title: Text('customer.account.delete_account_title'.tr()),
          content: Text('customer.account.delete_account_body'.tr()),
          actions: [
            TextButton(
              onPressed: () => Navigator.of(dialogContext).pop(false),
              child: Text('actions.cancel'.tr()),
            ),
            FilledButton(
              style: FilledButton.styleFrom(
                backgroundColor: colors.error,
                foregroundColor: colors.onError,
              ),
              onPressed: () => Navigator.of(dialogContext).pop(true),
              child: Text('customer.account.delete_account_confirm'.tr()),
            ),
          ],
        );
      },
    );
    if (confirmed != true) return;
    try {
      await api.deleteAccount();
    } on AppFailure catch (failure) {
      messenger.showSnackBar(SnackBar(content: Text(failureText(failure))));
      return;
    }
    await session.signOut();
    messenger.showSnackBar(SnackBar(content: Text('customer.account.account_deleted'.tr())));
    router.go(AppRoutes.foodCourt);
  }

  static Future<void> _signOut(BuildContext context, WidgetRef ref) async {
    final router = GoRouter.of(context);
    await ref.read(sessionControllerProvider.notifier).signOut();
    router.go(AppRoutes.foodCourt);
  }
}

class _SectionTitle extends StatelessWidget {
  const _SectionTitle(this.label);

  final String label;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsetsDirectional.only(start: AppSpace.xs, bottom: AppSpace.sm),
    child: Text(label, style: Theme.of(context).textTheme.titleMedium),
  );
}

class _Panel extends StatelessWidget {
  const _Panel({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    return DecoratedBox(
      decoration: BoxDecoration(
        color: tokens.surfaceRaised,
        borderRadius: AppRadius.lgAll,
        border: Border.all(color: tokens.border),
      ),
      child: ClipRRect(borderRadius: AppRadius.lgAll, child: child),
    );
  }
}

class _ProfileCard extends ConsumerWidget {
  const _ProfileCard({required this.user, required this.loading});

  final Me? user;
  final bool loading;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final scheme = theme.colorScheme;
    final me = user;
    final name = me == null || me.name.trim().isEmpty ? null : me.name.trim();

    return _Panel(
      child: Padding(
        padding: const EdgeInsets.all(AppSpace.lg),
        child: Row(
          children: [
            CircleAvatar(
              radius: 28,
              backgroundColor: scheme.primary.withValues(alpha: 0.12),
              child: Text(
                (name ?? '?').characters.first.toUpperCase(),
                style: theme.textTheme.titleLarge?.copyWith(color: scheme.primary),
              ),
            ),
            const SizedBox(width: AppSpace.lg),
            Expanded(
              child: loading
                  ? const Skeleton.line(width: 160)
                  : Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          name ?? 'customer.account.no_name'.tr(),
                          style: theme.textTheme.titleMedium,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                        ),
                        if (me != null)
                          Ltr(
                            child: Text(
                              me.phone,
                              style: theme.textTheme.bodyMedium?.copyWith(
                                color: tokens.textMuted,
                              ),
                            ),
                          ),
                      ],
                    ),
            ),
            IconButton(
              tooltip: 'customer.account.edit_name'.tr(),
              onPressed: me == null ? null : () => unawaited(_editName(context, ref, name)),
              icon: const Icon(Icons.edit_rounded),
            ),
          ],
        ),
      ),
    );
  }

  static Future<void> _editName(BuildContext context, WidgetRef ref, String? current) async {
    final messenger = ScaffoldMessenger.of(context);
    final name = await showDialog<String>(
      context: context,
      builder: (_) => _NameDialog(initial: current ?? ''),
    );
    if (name == null || name.trim().isEmpty) return;
    try {
      await ref.read(meProvider.notifier).save(name: name.trim());
    } on AppFailure catch (failure) {
      messenger.showSnackBar(SnackBar(content: Text(failureText(failure))));
    }
  }
}

class _NameDialog extends StatefulWidget {
  const _NameDialog({required this.initial});

  final String initial;

  @override
  State<_NameDialog> createState() => _NameDialogState();
}

class _NameDialogState extends State<_NameDialog> {
  late final TextEditingController _name = TextEditingController(text: widget.initial);

  @override
  void dispose() {
    _name.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: Text('customer.account.edit_name'.tr()),
      content: TextField(
        controller: _name,
        autofocus: true,
        maxLength: 100,
        textCapitalization: TextCapitalization.words,
        autofillHints: const [AutofillHints.name],
        decoration: InputDecoration(labelText: 'customer.account.name_label'.tr()),
        onSubmitted: (value) => Navigator.of(context).pop(value),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(),
          child: Text('actions.cancel'.tr()),
        ),
        FilledButton(
          onPressed: () => Navigator.of(context).pop(_name.text),
          child: Text('customer.account.save'.tr()),
        ),
      ],
    );
  }
}

class _Shortcuts extends StatelessWidget {
  const _Shortcuts();

  @override
  Widget build(BuildContext context) {
    return _Panel(
      child: Column(
        children: [
          ListTile(
            minTileHeight: 56,
            leading: const Icon(Icons.receipt_long_rounded),
            title: Text('customer.shell.orders'.tr()),
            trailing: const Icon(Icons.chevron_right_rounded),
            onTap: () => context.go(AppRoutes.orders),
          ),
          const Divider(height: 1),
          ListTile(
            minTileHeight: 56,
            leading: const Icon(Icons.account_balance_wallet_rounded),
            title: Text('customer.shell.wallet'.tr()),
            trailing: const Icon(Icons.chevron_right_rounded),
            onTap: () => context.go(AppRoutes.wallet),
          ),
        ],
      ),
    );
  }
}

class _AddressesCard extends ConsumerWidget {
  const _AddressesCard();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final addresses = ref.watch(addressesProvider);

    final Widget list = switch (addresses) {
      AsyncData(:final value) when value.isEmpty => Padding(
        padding: const EdgeInsets.all(AppSpace.lg),
        child: Text(
          'customer.account.no_addresses'.tr(),
          style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
        ),
      ),
      AsyncData(:final value) => Column(
        children: [
          for (final address in value) ...[
            ListTile(
              minTileHeight: 56,
              leading: Icon(
                address.isDefault ? Icons.home_rounded : Icons.place_outlined,
              ),
              title: Text(address.label),
              subtitle: address.summary == null ? null : Text(address.summary!),
              trailing: IconButton(
                tooltip: 'customer.account.delete_address'.tr(),
                onPressed: () => unawaited(_delete(context, ref, address)),
                icon: const Icon(Icons.delete_outline_rounded),
              ),
            ),
            const Divider(height: 1),
          ],
        ],
      ),
      AsyncError(:final error) => Padding(
        padding: const EdgeInsets.all(AppSpace.lg),
        child: Text(
          failureText(error),
          style: theme.textTheme.bodyMedium?.copyWith(color: tokens.danger),
        ),
      ),
      _ => const Padding(
        padding: EdgeInsets.all(AppSpace.lg),
        child: Skeleton.line(),
      ),
    };

    return _Panel(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          list,
          ListTile(
            minTileHeight: 56,
            leading: Icon(Icons.add_location_alt_rounded, color: theme.colorScheme.primary),
            title: Text('customer.account.add_address'.tr()),
            onTap: () => unawaited(_add(context, ref)),
          ),
        ],
      ),
    );
  }

  static Future<void> _add(BuildContext context, WidgetRef ref) async {
    final messenger = ScaffoldMessenger.of(context);
    final point = await showLocationPicker(context, apply: false);
    if (point == null || !context.mounted) return;
    final details = await showDialog<Map<String, Object?>>(
      context: context,
      builder: (_) => const _AddressDetailsDialog(),
    );
    if (details == null) return;
    try {
      await ref.read(customerApiProvider).saveAddress({
        ...details,
        'lat': point.lat,
        'lng': point.lng,
      });
      ref.invalidate(addressesProvider);
      messenger.showSnackBar(SnackBar(content: Text('customer.account.address_saved'.tr())));
    } on AppFailure catch (failure) {
      messenger.showSnackBar(SnackBar(content: Text(failureText(failure))));
    }
  }

  static Future<void> _delete(BuildContext context, WidgetRef ref, Address address) async {
    final messenger = ScaffoldMessenger.of(context);
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: Text('customer.account.delete_address'.tr()),
        content: Text('customer.account.delete_address_confirm'.tr(args: [address.label])),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: Text('actions.cancel'.tr()),
          ),
          FilledButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: Text('customer.account.delete'.tr()),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    try {
      await ref.read(customerApiProvider).deleteAddress(address.id);
      ref.invalidate(addressesProvider);
    } on AppFailure catch (failure) {
      messenger.showSnackBar(SnackBar(content: Text(failureText(failure))));
    }
  }
}

/// Label and door details for a new address. Pops the request body
/// (without the point).
class _AddressDetailsDialog extends StatefulWidget {
  const _AddressDetailsDialog();

  @override
  State<_AddressDetailsDialog> createState() => _AddressDetailsDialogState();
}

class _AddressDetailsDialogState extends State<_AddressDetailsDialog> {
  final _label = TextEditingController();
  final _street = TextEditingController();
  final _building = TextEditingController();
  final _floor = TextEditingController();
  final _apartment = TextEditingController();
  final _directions = TextEditingController();
  String? _labelError;

  @override
  void dispose() {
    for (final controller in [_label, _street, _building, _floor, _apartment, _directions]) {
      controller.dispose();
    }
    super.dispose();
  }

  void _save() {
    final label = _label.text.trim();
    if (label.isEmpty) {
      setState(() => _labelError = 'customer.account.label_required'.tr());
      return;
    }
    String? text(TextEditingController c) => c.text.trim().isEmpty ? null : c.text.trim();
    Navigator.of(context).pop(<String, Object?>{
      'label': label,
      'street': text(_street),
      'building': text(_building),
      'floor': text(_floor),
      'apartment': text(_apartment),
      'directions': text(_directions),
    });
  }

  @override
  Widget build(BuildContext context) {
    Widget field(TextEditingController controller, String key, {int maxLength = 60}) => Padding(
      padding: const EdgeInsets.only(bottom: AppSpace.sm),
      child: TextField(
        controller: controller,
        maxLength: maxLength,
        decoration: InputDecoration(labelText: key.tr(), counterText: ''),
      ),
    );

    return AlertDialog(
      title: Text('customer.account.add_address'.tr()),
      content: SizedBox(
        width: 420,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Padding(
                padding: const EdgeInsets.only(bottom: AppSpace.sm),
                child: TextField(
                  controller: _label,
                  autofocus: true,
                  maxLength: 40,
                  decoration: InputDecoration(
                    labelText: 'customer.account.address_label'.tr(),
                    hintText: 'customer.account.address_label_hint'.tr(),
                    errorText: _labelError,
                    counterText: '',
                  ),
                ),
              ),
              field(_street, 'customer.account.street', maxLength: 255),
              Row(
                children: [
                  Expanded(child: field(_building, 'customer.account.building')),
                  const SizedBox(width: AppSpace.sm),
                  Expanded(child: field(_floor, 'customer.account.floor', maxLength: 20)),
                  const SizedBox(width: AppSpace.sm),
                  Expanded(child: field(_apartment, 'customer.account.apartment', maxLength: 20)),
                ],
              ),
              field(_directions, 'customer.account.directions', maxLength: 500),
            ],
          ),
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(),
          child: Text('actions.cancel'.tr()),
        ),
        FilledButton(onPressed: _save, child: Text('customer.account.save'.tr())),
      ],
    );
  }
}

class _PreferencesCard extends ConsumerWidget {
  const _PreferencesCard();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final settings = ref.watch(settingsProvider);
    final language = context.locale.languageCode;

    return _Panel(
      child: Padding(
        padding: const EdgeInsets.all(AppSpace.lg),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text('customer.account.language'.tr(), style: theme.textTheme.labelLarge),
            const SizedBox(height: AppSpace.sm),
            SegmentedButton<String>(
              segments: const [
                ButtonSegment(value: 'ar', label: Text('العربية')),
                ButtonSegment(value: 'en', label: Text('English')),
              ],
              selected: {language},
              onSelectionChanged: (selection) =>
                  unawaited(_setLanguage(context, ref, selection.first)),
            ),
            const SizedBox(height: AppSpace.lg),
            Text('customer.account.appearance'.tr(), style: theme.textTheme.labelLarge),
            const SizedBox(height: AppSpace.sm),
            SegmentedButton<ThemeMode>(
              segments: [
                ButtonSegment(
                  value: ThemeMode.light,
                  icon: const Icon(Icons.light_mode_rounded),
                  label: Text('customer.account.theme_light'.tr()),
                ),
                ButtonSegment(
                  value: ThemeMode.dark,
                  icon: const Icon(Icons.dark_mode_rounded),
                  label: Text('customer.account.theme_dark'.tr()),
                ),
                ButtonSegment(
                  value: ThemeMode.system,
                  icon: const Icon(Icons.brightness_auto_rounded),
                  label: Text('customer.account.theme_system'.tr()),
                ),
              ],
              selected: {settings.themeMode},
              onSelectionChanged: (selection) =>
                  unawaited(ref.read(settingsProvider.notifier).setThemeMode(selection.first)),
            ),
          ],
        ),
      ),
    );
  }

  static Future<void> _setLanguage(BuildContext context, WidgetRef ref, String code) async {
    await context.setLocale(Locale(code));
    if (!ref.read(sessionControllerProvider).signedIn) return;
    try {
      await ref.read(meProvider.notifier).save(locale: code);
    } on AppFailure catch (failure) {
      debugPrint('Account: could not save the language: $failure');
    }
  }
}

/// Push needs this browser's permission too: offered under the
/// notification switches when push can work here.
class _BrowserPushRow extends ConsumerWidget {
  const _BrowserPushRow();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final push = ref.watch(webPushProvider);
    if (!push.supported) return const SizedBox.shrink();
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Padding(
      padding: const EdgeInsetsDirectional.only(top: AppSpace.md),
      child: _Panel(
        child: Padding(
          padding: const EdgeInsets.all(AppSpace.lg),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text('customer.notifications.browser_title'.tr(), style: theme.textTheme.titleSmall),
              const SizedBox(height: AppSpace.xxs),
              Text(
                'customer.notifications.browser_message'.tr(),
                style: theme.textTheme.bodySmall?.copyWith(color: tokens.textMuted),
              ),
              const SizedBox(height: AppSpace.md),
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: AppButton(
                  label: 'customer.push.enable'.tr(),
                  icon: Icons.notifications_active_rounded,
                  variant: AppButtonVariant.secondary,
                  onPressed: () => unawaited(_enablePush(context, push)),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  static Future<void> _enablePush(BuildContext context, WebPush push) async {
    final messenger = ScaffoldMessenger.of(context);
    final enabled = await push.optIn();
    messenger.showSnackBar(
      SnackBar(
        content: Text(enabled ? 'customer.push.enabled'.tr() : 'customer.push.blocked'.tr()),
      ),
    );
  }
}
