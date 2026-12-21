import 'dart:async';
import 'dart:convert';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/data_providers.dart';
import '../data/json.dart';
import '../data/key_value_store.dart';
import '../data/models.dart';
import '../session/session_controller.dart';
import '../shared/failure_text.dart';

/// Stable keys for tests.
abstract final class ProfileNudgeKeys {
  static const card = ValueKey('profile_nudge.card');
  static const cta = ValueKey('profile_nudge.cta');
  static const dismiss = ValueKey('profile_nudge.dismiss');
  static const sheet = ValueKey('profile_nudge.sheet');
  static const name = ValueKey('profile_nudge.name');
  static const birthday = ValueKey('profile_nudge.birthday');
  static const save = ValueKey('profile_nudge.save');
  static const later = ValueKey('profile_nudge.later');
}

/// What the nudge remembers on this device, per customer: until when it
/// rests after a dismissal, and whether the one-time sheet (after the first
/// delivered order) was shown.
@immutable
class ProfileNudgeMemory {
  const ProfileNudgeMemory({this.loaded = false, this.restUntil, this.sheetShown = false});

  /// False until the stored memory has been read: nothing shows before.
  final bool loaded;
  final DateTime? restUntil;
  final bool sheetShown;

  bool restingAt(DateTime now) => restUntil != null && now.isBefore(restUntil!);
}

/// The clock the nudge reads; tests move it.
final profileNudgeClockProvider = Provider<DateTime Function()>((ref) => DateTime.now);

/// Remembers dismissals so the nudge never nags: after "not now" it rests
/// for [rest] and comes back at most once in that time. Keyed by customer,
/// so another account on the same device starts fresh.
class ProfileNudgeController extends Notifier<ProfileNudgeMemory> {
  /// How long the nudge stays away after a dismissal.
  static const rest = Duration(days: 21);

  @override
  ProfileNudgeMemory build() {
    final userId = ref.watch(sessionControllerProvider.select((s) => s.user?.id));
    if (userId == null) return const ProfileNudgeMemory(loaded: true);
    unawaited(_load(userId));
    return const ProfileNudgeMemory();
  }

  KeyValueStore get _store => ref.read(keyValueStoreProvider);
  DateTime get _now => ref.read(profileNudgeClockProvider)();

  static String keyFor(int userId) => '${StoreKeys.prefix}profile_nudge.$userId';

  /// "Not now": rest for [rest].
  Future<void> dismiss() => _save(restUntil: _now.add(rest));

  /// The one-time sheet was shown; it also counts as a dismissal.
  Future<void> markSheetShown() => _save(restUntil: _now.add(rest), sheetShown: true);

  Future<void> _load(int userId) async {
    try {
      final raw = await _store.read(keyFor(userId));
      final data = raw == null ? const <String, Object?>{} : jsonObject(jsonDecode(raw));
      if (!ref.mounted) return;
      state = ProfileNudgeMemory(
        loaded: true,
        restUntil: optDateTime(data['rest_until']),
        sheetShown: boolOr(data['sheet_shown']),
      );
    } on Object catch (error) {
      debugPrint('Profile nudge: ignoring unreadable memory: $error');
      if (ref.mounted) state = const ProfileNudgeMemory(loaded: true);
    }
  }

  Future<void> _save({required DateTime restUntil, bool? sheetShown}) async {
    final userId = ref.read(sessionControllerProvider).user?.id;
    final next = ProfileNudgeMemory(
      loaded: true,
      restUntil: restUntil,
      sheetShown: sheetShown ?? state.sheetShown,
    );
    state = next;
    if (userId == null) return;
    try {
      await _store.write(
        keyFor(userId),
        jsonEncode({'rest_until': isoUtc(restUntil), 'sheet_shown': next.sheetShown}),
      );
    } on Object catch (error) {
      debugPrint('Profile nudge: could not save: $error');
    }
  }
}

final profileNudgeProvider = NotifierProvider<ProfileNudgeController, ProfileNudgeMemory>(
  ProfileNudgeController.new,
);

/// The signed-in customer when their profile still misses a name or a date
/// of birth; null otherwise (guests, complete profiles, not loaded yet).
Me? _incompleteMe(WidgetRef ref) {
  final me = ref.watch(meProvider).value;
  return me == null || me.profileComplete ? null : me;
}

/// The card on the home and account screens: "Add your birthday and get a
/// treat on your day". Shows only for a signed-in customer whose profile is
/// incomplete and while the nudge is not resting; never blocks anything.
///
/// With [offerSheetAfterDelivery] (the home screen), it also opens the
/// complete-profile sheet once, after the customer's first delivered order.
class ProfileNudgeCard extends ConsumerStatefulWidget {
  const ProfileNudgeCard({super.key, this.offerSheetAfterDelivery = false, this.padding});

  /// How long the home screen settles before the one-time sheet opens.
  static const sheetDelay = Duration(milliseconds: 2500);

  final bool offerSheetAfterDelivery;

  /// Space around the card when it shows (nothing takes space when hidden).
  final EdgeInsetsGeometry? padding;

  @override
  ConsumerState<ProfileNudgeCard> createState() => _ProfileNudgeCardState();
}

class _ProfileNudgeCardState extends ConsumerState<ProfileNudgeCard> {
  bool _sheetQueued = false;
  Timer? _sheetTimer;

  @override
  void dispose() {
    _sheetTimer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final me = _incompleteMe(ref);
    final memory = ref.watch(profileNudgeProvider);
    final now = ref.watch(profileNudgeClockProvider)();
    final visible = me != null && memory.loaded && !memory.restingAt(now);

    if (widget.offerSheetAfterDelivery &&
        me != null &&
        memory.loaded &&
        !memory.sheetShown &&
        me.deliveredOrders > 0 &&
        !_sheetQueued) {
      _sheetQueued = true;
      _sheetTimer = Timer(ProfileNudgeCard.sheetDelay, () => unawaited(_offerSheet()));
    }

    final reduceMotion = MediaQuery.disableAnimationsOf(context);
    return AnimatedSize(
      duration: reduceMotion ? Duration.zero : AppMotion.base,
      curve: AppMotion.standard,
      alignment: AlignmentDirectional.topCenter,
      child: AnimatedSwitcher(
        duration: reduceMotion ? Duration.zero : AppMotion.base,
        child: visible
            ? Padding(
                key: const ValueKey('nudge.on'),
                padding: widget.padding ?? EdgeInsets.zero,
                child: BirthdayNudgeCard(
                  onComplete: () => unawaited(showCompleteProfileSheet(context)),
                  onDismiss: () => unawaited(ref.read(profileNudgeProvider.notifier).dismiss()),
                ),
              )
            : const SizedBox(key: ValueKey('nudge.off'), width: double.infinity),
      ),
    );
  }

  Future<void> _offerSheet() async {
    if (!mounted) return;
    await ref.read(profileNudgeProvider.notifier).markSheetShown();
    if (!mounted) return;
    await showCompleteProfileSheet(context, afterDelivery: true);
  }
}

/// The card itself: deep brand colour with a gold edge, a gift mark and one
/// clear action. Dismissible with the close button.
class BirthdayNudgeCard extends StatelessWidget {
  const BirthdayNudgeCard({super.key, required this.onComplete, required this.onDismiss});

  final VoidCallback onComplete;
  final VoidCallback onDismiss;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final gold = scheme.secondary;
    final deep = Color.lerp(scheme.primary, Colors.black, 0.35) ?? scheme.primary;
    final onDeep = AppTheme.onColor(scheme.primary);
    final radius = BorderRadius.circular(AppRadius.xl);

    return Semantics(
      container: true,
      child: Container(
        key: ProfileNudgeKeys.card,
        decoration: BoxDecoration(
          borderRadius: radius,
          gradient: LinearGradient(
            begin: AlignmentDirectional.topStart,
            end: AlignmentDirectional.bottomEnd,
            colors: [scheme.primary, deep],
          ),
          border: Border.all(color: gold.withValues(alpha: 0.55)),
          boxShadow: [
            BoxShadow(
              color: scheme.primary.withValues(alpha: 0.28),
              blurRadius: 24,
              offset: const Offset(0, 10),
            ),
          ],
        ),
        child: ClipRRect(
          borderRadius: radius,
          child: Stack(
            children: [
              // A soft gold glow behind the gift mark.
              PositionedDirectional(
                top: -60,
                end: -40,
                child: IgnorePointer(
                  child: Container(
                    width: 200,
                    height: 200,
                    decoration: BoxDecoration(
                      shape: BoxShape.circle,
                      gradient: RadialGradient(
                        colors: [gold.withValues(alpha: 0.32), gold.withValues(alpha: 0)],
                      ),
                    ),
                  ),
                ),
              ),
              Padding(
                padding: const EdgeInsetsDirectional.fromSTEB(
                  AppSpace.lg,
                  AppSpace.lg,
                  AppSpace.xl,
                  AppSpace.lg,
                ),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    _GiftMark(gold: gold, deep: deep),
                    const SizedBox(width: AppSpace.md),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'customer.profile.nudge_eyebrow'.tr().toUpperCase(),
                            style: theme.textTheme.labelSmall?.copyWith(
                              color: gold,
                              fontWeight: FontWeight.w800,
                              letterSpacing: 1.4,
                            ),
                          ),
                          const SizedBox(height: AppSpace.xxs),
                          Text(
                            'customer.profile.nudge_title'.tr(),
                            style: theme.textTheme.titleMedium?.copyWith(
                              color: onDeep,
                              fontWeight: FontWeight.w800,
                              height: 1.25,
                            ),
                          ),
                          const SizedBox(height: AppSpace.xs),
                          Text(
                            'customer.profile.nudge_body'.tr(),
                            style: theme.textTheme.bodySmall?.copyWith(
                              color: onDeep.withValues(alpha: 0.82),
                              height: 1.4,
                            ),
                          ),
                          const SizedBox(height: AppSpace.md),
                          _GoldPill(
                            key: ProfileNudgeKeys.cta,
                            label: 'customer.profile.nudge_cta'.tr(),
                            gold: gold,
                            ink: deep,
                            onTap: onComplete,
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
              PositionedDirectional(
                top: AppSpace.xxs,
                end: AppSpace.xxs,
                child: IconButton(
                  key: ProfileNudgeKeys.dismiss,
                  tooltip: 'customer.profile.not_now'.tr(),
                  visualDensity: VisualDensity.compact,
                  onPressed: onDismiss,
                  icon: Icon(Icons.close_rounded, size: 18, color: onDeep.withValues(alpha: 0.7)),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _GiftMark extends StatelessWidget {
  const _GiftMark({required this.gold, required this.deep});

  final Color gold;
  final Color deep;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: 52,
      height: 52,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        gradient: LinearGradient(
          begin: AlignmentDirectional.topStart,
          end: AlignmentDirectional.bottomEnd,
          colors: [Color.lerp(gold, Colors.white, 0.35) ?? gold, gold],
        ),
        boxShadow: [BoxShadow(color: gold.withValues(alpha: 0.4), blurRadius: 14)],
      ),
      child: Icon(Icons.cake_rounded, color: deep, size: 26),
    );
  }
}

class _GoldPill extends StatelessWidget {
  const _GoldPill({
    super.key,
    required this.label,
    required this.gold,
    required this.ink,
    required this.onTap,
  });

  final String label;
  final Color gold;
  final Color ink;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: gold,
      shape: const StadiumBorder(),
      child: InkWell(
        customBorder: const StadiumBorder(),
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg, vertical: AppSpace.sm),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Flexible(
                child: Text(
                  label,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: Theme.of(context).textTheme.labelLarge?.copyWith(
                    color: ink,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
              const SizedBox(width: AppSpace.xs),
              Icon(Icons.arrow_forward_rounded, size: 18, color: ink),
            ],
          ),
        ),
      ),
    );
  }
}

/// Opens the complete-profile sheet: full name and date of birth. Resolves
/// to true when the customer saved. Closing it counts as "not now".
Future<bool> showCompleteProfileSheet(BuildContext context, {bool afterDelivery = false}) async {
  final saved = await showModalBottomSheet<bool>(
    context: context,
    isScrollControlled: true,
    showDragHandle: true,
    useSafeArea: true,
    builder: (_) => CompleteProfileSheet(afterDelivery: afterDelivery),
  );
  if (saved == true && context.mounted) {
    unawaited(HapticFeedback.mediumImpact());
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text('customer.profile.saved'.tr())));
  }
  return saved ?? false;
}

/// The latest date of birth the app accepts today: 13 years ago.
DateTime latestBirthday(DateTime today) {
  final day = DateTime(today.year - 13, today.month, today.day);
  // 29 February in a year without one rolls into March: keep the 28th.
  return day.month == today.month ? day : DateTime(today.year - 13, today.month + 1, 0);
}

/// `8 March 1994` / `8 مارس 1994`, with Western digits like the rest of the app.
String formatBirthday(DateTime date) {
  final months = 'customer.profile.months'.tr().split('|');
  final month = months.length == 12 ? months[date.month - 1] : '${date.month}';
  return '${date.day} $month ${date.year}';
}

/// Full name and date of birth in one short form. The date of birth is set
/// once: the sheet says so, and shows a date already set as locked.
class CompleteProfileSheet extends ConsumerStatefulWidget {
  const CompleteProfileSheet({super.key, this.afterDelivery = false});

  /// Opened by itself after the first delivered order: a warmer opening line.
  final bool afterDelivery;

  @override
  ConsumerState<CompleteProfileSheet> createState() => _CompleteProfileSheetState();
}

class _CompleteProfileSheetState extends ConsumerState<CompleteProfileSheet> {
  late final Me? _me = ref.read(meProvider).value;
  late final TextEditingController _name = TextEditingController(text: _me?.name.trim() ?? '');
  late DateTime? _birthday = _me?.birthday;
  bool _saving = false;
  String? _nameError;
  String? _birthdayError;

  bool get _locked => _me?.birthday != null;

  @override
  void dispose() {
    _name.dispose();
    super.dispose();
  }

  Future<void> _pickBirthday() async {
    if (_locked) return;
    final today = ref.read(profileNudgeClockProvider)();
    final last = latestBirthday(today);
    final first = DateTime(1900);
    final suggested = DateTime(today.year - 25, today.month, 1);
    final initial = _birthday ?? (suggested.isAfter(last) ? last : suggested);
    final picked = await showDatePicker(
      context: context,
      initialDate: initial,
      firstDate: first,
      lastDate: last,
      initialDatePickerMode: DatePickerMode.year,
      helpText: 'customer.profile.birthday_picker'.tr(),
      confirmText: 'customer.profile.birthday_pick'.tr(),
      builder: (context, child) {
        final theme = Theme.of(context);
        final scheme = theme.colorScheme;
        return Theme(
          data: theme.copyWith(
            datePickerTheme: DatePickerThemeData(
              headerBackgroundColor: scheme.primary,
              headerForegroundColor: AppTheme.onColor(scheme.primary),
              todayBorder: BorderSide(color: scheme.secondary),
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(AppRadius.xl)),
            ),
          ),
          child: child ?? const SizedBox.shrink(),
        );
      },
    );
    if (picked == null || !mounted) return;
    setState(() {
      _birthday = DateTime(picked.year, picked.month, picked.day);
      _birthdayError = null;
    });
  }

  void _later() {
    unawaited(ref.read(profileNudgeProvider.notifier).dismiss());
    Navigator.of(context).pop(false);
  }

  Future<void> _save() async {
    final name = _name.text.trim();
    setState(() {
      _nameError = name.length < 2 ? 'customer.profile.name_required'.tr() : null;
      _birthdayError = _birthday == null ? 'customer.profile.birthday_required'.tr() : null;
    });
    if (_nameError != null || _birthdayError != null) return;

    setState(() => _saving = true);
    try {
      final me = ref.read(meProvider.notifier);
      final newName = name == _me?.name.trim() ? null : name;
      await me.save(name: newName, birthday: _locked ? null : _birthday);
      if (mounted) Navigator.of(context).pop(true);
    } on ValidationFailure catch (failure) {
      if (!mounted) return;
      setState(() {
        _saving = false;
        _nameError = failure.errorFor('name');
        _birthdayError = failure.errorFor('birthday');
        if (_nameError == null && _birthdayError == null) _birthdayError = failureText(failure);
      });
    } on AppFailure catch (failure) {
      if (!mounted) return;
      setState(() => _saving = false);
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(SnackBar(content: Text(failureText(failure))));
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final scheme = theme.colorScheme;
    final tokens = AppTokens.of(context);
    final birthday = _birthday;
    final insets = MediaQuery.viewInsetsOf(context).bottom;
    final deep = Color.lerp(scheme.primary, Colors.black, 0.35) ?? scheme.primary;
    final title = widget.afterDelivery
        ? 'customer.profile.sheet_title_after_order'
        : 'customer.profile.sheet_title';

    return Padding(
      key: ProfileNudgeKeys.sheet,
      padding: EdgeInsets.only(bottom: insets),
      child: SingleChildScrollView(
        padding: const EdgeInsets.fromLTRB(AppSpace.xl, 0, AppSpace.xl, AppSpace.xl),
        child: _SheetFrame(
          maxWidth: 520,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            mainAxisSize: MainAxisSize.min,
            children: [
              Center(child: _GiftMark(gold: scheme.secondary, deep: deep)),
              const SizedBox(height: AppSpace.md),
              Text(
                title.tr(),
                textAlign: TextAlign.center,
                style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800),
              ),
              const SizedBox(height: AppSpace.xs),
              Text(
                'customer.profile.sheet_body'.tr(),
                textAlign: TextAlign.center,
                style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted, height: 1.4),
              ),
              const SizedBox(height: AppSpace.xl),
              TextField(
                key: ProfileNudgeKeys.name,
                controller: _name,
                maxLength: 80,
                textCapitalization: TextCapitalization.words,
                autofillHints: const [AutofillHints.name],
                textInputAction: TextInputAction.done,
                decoration: InputDecoration(
                  labelText: 'customer.profile.full_name'.tr(),
                  prefixIcon: const Icon(Icons.person_outline_rounded),
                  errorText: _nameError,
                  counterText: '',
                ),
                onChanged: (_) {
                  if (_nameError != null) setState(() => _nameError = null);
                },
              ),
              const SizedBox(height: AppSpace.md),
              InkWell(
                key: ProfileNudgeKeys.birthday,
                borderRadius: BorderRadius.circular(AppRadius.md),
                onTap: _locked || _saving ? null : () => unawaited(_pickBirthday()),
                child: InputDecorator(
                  isEmpty: birthday == null,
                  decoration: InputDecoration(
                    labelText: 'customer.profile.birthday'.tr(),
                    prefixIcon: const Icon(Icons.cake_outlined),
                    suffixIcon: Icon(
                      _locked ? Icons.lock_outline_rounded : Icons.calendar_month_rounded,
                      color: tokens.textMuted,
                    ),
                    errorText: _birthdayError,
                    errorMaxLines: 3,
                    helperText: _locked
                        ? 'customer.profile.birthday_locked'.tr()
                        : 'customer.profile.birthday_once'.tr(),
                    helperMaxLines: 3,
                  ),
                  child: Text(
                    birthday == null ? '' : formatBirthday(birthday),
                    style: theme.textTheme.bodyLarge,
                  ),
                ),
              ),
              const SizedBox(height: AppSpace.xl),
              AppButton(
                key: ProfileNudgeKeys.save,
                label: 'customer.profile.save'.tr(),
                icon: Icons.check_rounded,
                size: AppButtonSize.large,
                expand: true,
                isLoading: _saving,
                onPressed: _saving ? null : () => unawaited(_save()),
              ),
              const SizedBox(height: AppSpace.xs),
              TextButton(
                key: ProfileNudgeKeys.later,
                onPressed: _saving ? null : _later,
                child: Text('customer.profile.not_now'.tr()),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Centres the sheet's content and caps its width on wide screens.
class _SheetFrame extends StatelessWidget {
  const _SheetFrame({required this.maxWidth, required this.child});

  final double maxWidth;
  final Widget child;

  @override
  Widget build(BuildContext context) => Align(
    alignment: Alignment.topCenter,
    heightFactor: 1,
    child: ConstrainedBox(constraints: BoxConstraints(maxWidth: maxWidth), child: child),
  );
}
