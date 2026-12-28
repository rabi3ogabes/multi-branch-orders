import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/data_providers.dart';
import '../data/models.dart';
import '../drive_thru/my_cars_section.dart';
import '../location/address_plate.dart';
import '../location/location_picker_sheet.dart';
import '../profile/profile_nudge.dart';
import '../push/web_push.dart';
import '../session/session_controller.dart';
import '../shared/brand_theme.dart';
import '../shared/failure_text.dart';
import '../shared/ltr.dart';
import '../shared/soft_section.dart';
import '../shell/app_routes.dart';
import 'app_settings.dart';
import 'notification_preferences_card.dart';

/// Profile, saved addresses, saved cars, notifications, language,
/// appearance and sign-out. The shell shows a sign-in prompt to guests instead.
class AccountScreen extends ConsumerWidget {
  const AccountScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final me = ref.watch(meProvider);
    final user = me.value ?? ref.watch(sessionControllerProvider).user;

    return ListView(
      padding: const EdgeInsets.only(top: AppSpace.lg, bottom: AppSpace.xxxl),
      children: [
        ContentFrame(
          maxWidth: 720,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Semantics(
                header: true,
                child: Text(
                  'customer.account.title'.tr(),
                  style: theme.textTheme.headlineLarge?.copyWith(
                    fontWeight: FontWeight.w800,
                    letterSpacing: -0.8,
                  ),
                ),
              ),
              const SizedBox(height: AppSpace.xl),
              _ProfileCard(user: user, loading: me.isLoading && user == null),
              const SizedBox(height: AppSpace.xl),
              const ProfileNudgeCard(padding: EdgeInsetsDirectional.only(bottom: AppSpace.xl)),
              if (user != null) ...[
                _BirthdayGroup(birthday: user.birthday),
                const SizedBox(height: AppSpace.md),
              ],
              const _Shortcuts(),
              const SizedBox(height: AppSpace.xl),
              _SectionTitle('customer.account.addresses'.tr()),
              const _AddressesCard(),
              const SizedBox(height: AppSpace.xl),
              _SectionTitle('customer.drive_thru.cars_title'.tr()),
              const MyCarsCard(),
              const SizedBox(height: AppSpace.xl),
              _SectionTitle('customer.notifications.title'.tr()),
              const NotificationPreferencesCard(),
              const _BrowserPushRow(),
              const SizedBox(height: AppSpace.xl),
              _SectionTitle('customer.account.preferences'.tr()),
              const _PreferencesCard(),
              const SizedBox(height: AppSpace.xl),
              SoftGroup(
                children: [
                  SoftTile(
                    icon: Icons.logout_rounded,
                    title: 'customer.shell.sign_out'.tr(),
                    onTap: () => unawaited(_signOut(context, ref)),
                  ),
                ],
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
    padding: const EdgeInsetsDirectional.only(start: AppSpace.xs, bottom: AppSpace.md),
    child: Semantics(
      header: true,
      child: Text(
        label,
        style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800),
      ),
    ),
  );
}

/// A soft white card that keeps ink splashes for the rows inside.
class _Panel extends StatelessWidget {
  const _Panel({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    return SoftCard(
      padding: EdgeInsets.zero,
      child: Material(type: MaterialType.transparency, child: child),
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

    final onColor = AppTheme.onColor(scheme.primary);
    return Row(
      children: [
        Container(
          width: 76,
          height: 76,
          alignment: Alignment.center,
          decoration: BoxDecoration(
            shape: BoxShape.circle,
            gradient: LinearGradient(
              begin: AlignmentDirectional.topStart,
              end: AlignmentDirectional.bottomEnd,
              colors: [
                Color.lerp(scheme.primary, Colors.white, 0.12) ?? scheme.primary,
                Color.lerp(scheme.primary, Colors.black, 0.3) ?? scheme.primary,
              ],
            ),
            border: Border.all(color: scheme.secondary, width: 2.5),
            boxShadow: [
              BoxShadow(
                color: scheme.primary.withValues(alpha: 0.25),
                blurRadius: 16,
                offset: const Offset(0, 6),
              ),
            ],
          ),
          child: name == null
              ? Icon(Icons.person_rounded, size: 36, color: onColor)
              : Text(
                  name.characters.first.toUpperCase(),
                  style: theme.textTheme.headlineMedium?.copyWith(
                    color: onColor,
                    fontWeight: FontWeight.w800,
                  ),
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
                      style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                    if (me != null)
                      Ltr(
                        child: Text(
                          me.phone,
                          style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
                        ),
                      ),
                  ],
                ),
        ),
        const SizedBox(width: AppSpace.sm),
        RoundIconButton(
          icon: Icons.edit_rounded,
          iconSize: 20,
          tooltip: 'customer.account.edit_name'.tr(),
          onTap: me == null ? null : () => unawaited(_editName(context, ref, name)),
        ),
      ],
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

/// The date of birth: "add it for a treat" until it is set, then shown
/// with a lock (customers set it once; HQ corrects it on request).
class _BirthdayGroup extends StatelessWidget {
  const _BirthdayGroup({required this.birthday});

  final DateTime? birthday;

  @override
  Widget build(BuildContext context) {
    final birthday = this.birthday;
    final muted = AppTokens.of(context).textMuted;
    return SoftGroup(
      children: [
        SoftTile(
          icon: Icons.cake_rounded,
          title: 'customer.profile.birthday'.tr(),
          subtitle: birthday == null
              ? 'customer.profile.birthday_add'.tr()
              : formatBirthday(birthday),
          trailing: birthday == null
              ? null
              : Icon(Icons.lock_outline_rounded, size: 20, color: muted),
          onTap: birthday == null
              ? () => unawaited(showCompleteProfileSheet(context))
              : () => _explainLock(context),
        ),
      ],
    );
  }

  static void _explainLock(BuildContext context) {
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text('customer.profile.birthday_locked'.tr())));
  }
}

class _Shortcuts extends StatelessWidget {
  const _Shortcuts();

  @override
  Widget build(BuildContext context) {
    return SoftGroup(
      children: [
        SoftTile(
          icon: Icons.receipt_long_rounded,
          title: 'customer.shell.orders'.tr(),
          onTap: () => context.go(AppRoutes.orders),
        ),
        SoftTile(
          icon: Icons.redeem_rounded,
          title: 'customer.shell.wallet'.tr(),
          onTap: () => context.go(AppRoutes.wallet),
        ),
      ],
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
            SoftTile(
              icon: address.isDefault ? Icons.home_rounded : Icons.place_outlined,
              title: address.label,
              subtitle: address.summary,
              trailing: IconButton(
                tooltip: 'customer.account.delete_address'.tr(),
                onPressed: () => unawaited(_delete(context, ref, address)),
                icon: Icon(Icons.delete_outline_rounded, color: tokens.textMuted),
              ),
            ),
            Divider(height: 1, thickness: 1, indent: 72, color: FreshStyle.of(context).line),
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
          SoftTile(
            icon: Icons.add_location_alt_rounded,
            title: 'customer.account.add_address'.tr(),
            onTap: () => unawaited(_add(context, ref)),
            trailing: Icon(Icons.add_rounded, color: theme.colorScheme.primary),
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
  // Zone, street and building, typed on the blue plate.
  final _plate = <String, String>{};
  final _floor = TextEditingController();
  final _apartment = TextEditingController();
  final _directions = TextEditingController();
  final _phone = TextEditingController();
  final _carPlate = TextEditingController();
  String? _labelError;

  @override
  void dispose() {
    for (final controller in [_label, _floor, _apartment, _directions, _phone, _carPlate]) {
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
    String? plate(String key) => (_plate[key] ?? '').trim().isEmpty ? null : _plate[key]!.trim();
    Navigator.of(context).pop(<String, Object?>{
      'label': label,
      'zone': plate('zone'),
      'street': plate('street'),
      'building': plate('building'),
      'floor': text(_floor),
      'apartment': text(_apartment),
      'directions': text(_directions),
      'phone': text(_phone),
      'car_plate': text(_carPlate),
    });
  }

  @override
  Widget build(BuildContext context) {
    Widget field(
      TextEditingController controller,
      String key, {
      int maxLength = 60,
      TextInputType? keyboardType,
    }) => Padding(
      padding: const EdgeInsets.only(bottom: AppSpace.sm),
      child: TextField(
        controller: controller,
        maxLength: maxLength,
        keyboardType: keyboardType,
        inputFormatters: [if (keyboardType == TextInputType.phone) const LatinDigitsFormatter()],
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
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Text(
                  'customer.location.plate_hint'.tr(),
                  style: Theme.of(context).textTheme.bodySmall,
                ),
              ),
              const SizedBox(height: AppSpace.xs),
              AddressPlateForm(values: _plate, onChanged: (field, value) => _plate[field] = value),
              const SizedBox(height: AppSpace.md),
              Row(
                children: [
                  Expanded(child: field(_floor, 'customer.account.floor', maxLength: 20)),
                  const SizedBox(width: AppSpace.sm),
                  Expanded(child: field(_apartment, 'customer.account.apartment', maxLength: 20)),
                ],
              ),
              Row(
                children: [
                  Expanded(
                    child: field(_phone, 'customer.account.phone', maxLength: 20, keyboardType: TextInputType.phone),
                  ),
                  const SizedBox(width: AppSpace.sm),
                  Expanded(child: field(_carPlate, 'customer.account.car_plate', maxLength: 15)),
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
    final settings = ref.watch(settingsProvider);
    final language = context.locale.languageCode;

    return _Panel(
      child: Padding(
        padding: const EdgeInsets.all(AppSpace.lg),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            _PreferenceLabel(icon: Icons.translate_rounded, label: 'customer.account.language'.tr()),
            const SizedBox(height: AppSpace.md),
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
            Divider(height: 1, color: FreshStyle.of(context).line),
            const SizedBox(height: AppSpace.lg),
            _PreferenceLabel(
              icon: Icons.contrast_rounded,
              label: 'customer.account.appearance'.tr(),
            ),
            const SizedBox(height: AppSpace.md),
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

/// A round icon and a label over a preference's choices.
class _PreferenceLabel extends StatelessWidget {
  const _PreferenceLabel({required this.icon, required this.label});

  final IconData icon;
  final String label;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        SoftIconDisc(icon: icon, size: 36),
        const SizedBox(width: AppSpace.md),
        Expanded(
          child: Text(
            label,
            style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w600),
          ),
        ),
      ],
    );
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
              Row(
                children: [
                  const SoftIconDisc(icon: Icons.notifications_active_outlined, size: 36),
                  const SizedBox(width: AppSpace.md),
                  Expanded(
                    child: Text(
                      (push.onPhone
                              ? 'customer.notifications.phone_title'
                              : 'customer.notifications.browser_title')
                          .tr(),
                      style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w600),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: AppSpace.xxs),
              Text(
                (push.onPhone
                        ? 'customer.notifications.phone_message'
                        : 'customer.notifications.browser_message')
                    .tr(),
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
    final result = await push.optIn();
    messenger.showSnackBar(
      SnackBar(
        content: Text(optInMessage(push, result)),
      ),
    );
  }
}
