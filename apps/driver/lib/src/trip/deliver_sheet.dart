import 'dart:async';
import 'dart:io';
import 'dart:math' as math;

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/models.dart';
import '../shared/formatters.dart';
import '../shared/ltr.dart';

/// What the deliver sheet collected.
@immutable
class DeliverInput {
  const DeliverInput.otp(String this.otp, {this.cashCollected})
    : method = ProofMethod.otp,
      photoPath = null;

  const DeliverInput.photo(String this.photoPath, {this.cashCollected})
    : method = ProofMethod.photo,
      otp = null;

  /// Handed over without a code, where the admin turned the code off.
  const DeliverInput.handed({this.cashCollected})
    : method = ProofMethod.handed,
      otp = null,
      photoPath = null;

  final ProofMethod method;
  final String? otp;
  final String? photoPath;

  /// Minor units, only for cash orders.
  final int? cashCollected;
}

/// Takes a proof photo with the camera. Returns the file path, or null.
typedef ProofPhotoTaker = Future<String?> Function();

Future<String?> _takeWithCamera() async {
  try {
    final file = await ImagePicker().pickImage(
      source: ImageSource.camera,
      preferredCameraDevice: CameraDevice.rear,
      maxWidth: 1600,
      imageQuality: 75,
    );
    return file?.path;
  } on Object catch (error) {
    debugPrint('Proof photo failed: $error');
    return null;
  }
}

/// The camera, overridable in tests.
final proofPhotoTakerProvider = Provider<ProofPhotoTaker>((ref) => _takeWithCamera);

/// Decimal places of [currency] (SAR 2, KWD 3, JPY 0).
int currencyDigits(String currency) =>
    NumberFormat.simpleCurrency(name: currency).decimalDigits ?? 2;

/// `6400` → `64.00` for an editable field (no symbol, Western digits).
String minorToInput(int minor, String currency) {
  final digits = currencyDigits(currency);
  return (minor / math.pow(10, digits)).toStringAsFixed(digits);
}

/// `64`, `64.5`, `64,50` or `٦٤٫٥٠` → minor units; null when not a valid
/// non-negative amount with at most the currency's decimals.
int? inputToMinor(String text, String currency) {
  final digits = currencyDigits(currency);
  final normalised = MoneyText.toWesternDigits(text.trim()).replaceAll(',', '.');
  if (normalised.isEmpty) return null;
  final match = RegExp(r'^(\d+)(?:\.(\d*))?$').firstMatch(normalised);
  if (match == null) return null;
  final fraction = match.group(2) ?? '';
  if (fraction.length > digits) return null;
  final whole = int.tryParse(match.group(1)!);
  if (whole == null) return null;
  final scale = math.pow(10, digits).toInt();
  final cents = fraction.isEmpty ? 0 : int.parse(fraction.padRight(digits, '0'));
  return whole * scale + cents;
}

/// Keys for widget tests.
abstract final class DeliverSheetKeys {
  static const otp = ValueKey('deliver-otp');
  static const handed = ValueKey('deliver-handed');
  static const cash = ValueKey('deliver-cash');
  static const photo = ValueKey('deliver-photo');
  static const confirm = ValueKey('deliver-confirm');
}

/// Proof of delivery: the customer's 4-digit code, or a photo of the bag at
/// the door; where the admin turned the code off, a plain "handed over"
/// instead of the code. For cash orders also the amount collected
/// (prefilled, editable).
Future<DeliverInput?> showDeliverSheet(
  BuildContext context, {
  required TripStop stop,
  required String currency,
}) => showAppSheet<DeliverInput>(
  context,
  title: 'driver.deliver.title'.tr(),
  builder: (_) => DeliverSheet(stop: stop, currency: currency),
);

class DeliverSheet extends ConsumerStatefulWidget {
  const DeliverSheet({super.key, required this.stop, required this.currency});

  final TripStop stop;
  final String currency;

  @override
  ConsumerState<DeliverSheet> createState() => _DeliverSheetState();
}

class _DeliverSheetState extends ConsumerState<DeliverSheet> {
  final TextEditingController _otp = TextEditingController();
  late final TextEditingController _cash = TextEditingController(
    text: minorToInput(widget.stop.cashToCollect, widget.currency),
  );
  late ProofMethod _method = widget.stop.requiresCode ? ProofMethod.otp : ProofMethod.handed;
  String? _photoPath;
  bool _takingPhoto = false;

  @override
  void initState() {
    super.initState();
    _otp.addListener(_changed);
    _cash.addListener(_changed);
  }

  @override
  void dispose() {
    _otp.dispose();
    _cash.dispose();
    super.dispose();
  }

  void _changed() => setState(() {});

  int? get _cashMinor => widget.stop.isCash ? inputToMinor(_cash.text, widget.currency) : null;

  bool get _proofReady => switch (_method) {
    ProofMethod.otp => _otp.text.length == 4,
    ProofMethod.photo => _photoPath != null,
    ProofMethod.handed => true,
  };

  bool get _canConfirm => _proofReady && (!widget.stop.isCash || _cashMinor != null);

  Future<void> _takePhoto() async {
    setState(() => _takingPhoto = true);
    final path = await ref.read(proofPhotoTakerProvider)();
    if (!mounted) return;
    setState(() {
      _takingPhoto = false;
      if (path != null) _photoPath = path;
    });
  }

  void _confirm() {
    if (!_canConfirm) return;
    final cash = _cashMinor;
    final input = switch (_method) {
      ProofMethod.otp => DeliverInput.otp(_otp.text, cashCollected: cash),
      ProofMethod.photo => DeliverInput.photo(_photoPath!, cashCollected: cash),
      ProofMethod.handed => DeliverInput.handed(cashCollected: cash),
    };
    Navigator.of(context).pop(input);
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final stop = widget.stop;
    final locale = Localizations.localeOf(context).languageCode;
    final cash = _cashMinor;
    final differs = stop.isCash && cash != null && cash != stop.cashToCollect;

    return SingleChildScrollView(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (stop.isCash) ...[
            CollectCashBanner(
              amount: formatMoney(stop.cashToCollect, widget.currency, locale: locale),
            ),
            const SizedBox(height: AppSpace.lg),
          ],
          SegmentedButton<ProofMethod>(
            segments: [
              if (stop.requiresCode)
                ButtonSegment(
                  value: ProofMethod.otp,
                  icon: const Icon(Icons.pin_rounded),
                  label: Text('driver.deliver.method_otp'.tr()),
                )
              else
                ButtonSegment(
                  value: ProofMethod.handed,
                  icon: const Icon(Icons.handshake_rounded),
                  label: Text('driver.deliver.method_handed'.tr()),
                ),
              ButtonSegment(
                value: ProofMethod.photo,
                icon: const Icon(Icons.photo_camera_rounded),
                label: Text('driver.deliver.method_photo'.tr()),
              ),
            ],
            selected: {_method},
            showSelectedIcon: false,
            onSelectionChanged: (selection) => setState(() => _method = selection.first),
          ),
          const SizedBox(height: AppSpace.lg),
          AnimatedSwitcher(
            duration: AppMotion.base,
            switchInCurve: AppMotion.standard,
            switchOutCurve: AppMotion.exit,
            child: switch (_method) {
              ProofMethod.otp => Column(
                key: const ValueKey('otp'),
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text('driver.deliver.otp_hint'.tr(), style: theme.textTheme.bodyMedium),
                  const SizedBox(height: AppSpace.sm),
                  TextField(
                    key: DeliverSheetKeys.otp,
                    controller: _otp,
                    autofocus: true,
                    keyboardType: TextInputType.number,
                    textInputAction: TextInputAction.done,
                    textAlign: TextAlign.center,
                    textDirection: kLtr,
                    maxLength: 4,
                    inputFormatters: [const LatinDigitsFormatter(), FilteringTextInputFormatter.digitsOnly],
                    onSubmitted: (_) => _confirm(),
                    style: theme.textTheme.displaySmall?.copyWith(
                      letterSpacing: 16,
                      fontFeatures: AppTypography.tabular,
                    ),
                    decoration: InputDecoration(
                      counterText: '',
                      hintText: '••••',
                      border: const OutlineInputBorder(borderRadius: AppRadius.lgAll),
                      hintStyle: theme.textTheme.displaySmall?.copyWith(
                        color: tokens.textMuted.withValues(alpha: 0.5),
                        letterSpacing: 16,
                      ),
                    ),
                  ),
                ],
              ),
              ProofMethod.handed => const _HandedNote(key: DeliverSheetKeys.handed),
              ProofMethod.photo => _PhotoPicker(
                key: const ValueKey('photo'),
                path: _photoPath,
                busy: _takingPhoto,
                onTake: () => unawaited(_takePhoto()),
              ),
            },
          ),
          if (stop.isCash) ...[
            const SizedBox(height: AppSpace.xl),
            TextField(
              key: DeliverSheetKeys.cash,
              controller: _cash,
              keyboardType: const TextInputType.numberWithOptions(decimal: true),
              textDirection: kLtr,
              inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'[0-9٠-٩.,٫]'))],
              style: theme.textTheme.headlineSmall?.copyWith(fontFeatures: AppTypography.tabular),
              decoration: InputDecoration(
                labelText: 'driver.deliver.cash_label'.tr(),
                suffixText: widget.currency,
                border: const OutlineInputBorder(borderRadius: AppRadius.lgAll),
                errorText: cash == null ? 'driver.deliver.cash_invalid'.tr() : null,
                helperText: differs ? 'driver.deliver.cash_differs'.tr() : null,
                helperStyle: TextStyle(color: tokens.warning),
              ),
            ),
          ],
          const SizedBox(height: AppSpace.xl),
          AppButton(
            key: DeliverSheetKeys.confirm,
            label: 'driver.deliver.confirm'.tr(),
            icon: Icons.check_circle_rounded,
            size: AppButtonSize.kitchen,
            expand: true,
            onPressed: _canConfirm ? _confirm : null,
          ),
        ],
      ),
    );
  }
}

/// "Collect SAR 64.00": the one thing a driver must not forget on a cash order.
class CollectCashBanner extends StatelessWidget {
  const CollectCashBanner({super.key, required this.amount});

  final String amount;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Semantics(
      liveRegion: true,
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg, vertical: AppSpace.md),
        decoration: BoxDecoration(
          color: tokens.warningSoft,
          borderRadius: AppRadius.lgAll,
          border: Border.all(color: tokens.warning.withValues(alpha: 0.5)),
        ),
        child: Row(
          children: [
            Icon(Icons.payments_rounded, color: tokens.warning, size: 32),
            const SizedBox(width: AppSpace.md),
            Expanded(
              child: Text(
                'driver.trip.collect'.tr(args: [amount]),
                style: theme.textTheme.headlineSmall?.copyWith(
                  color: tokens.warning,
                  fontFeatures: AppTypography.tabular,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// "Hand the order to the customer": the whole proof where no code is asked.
class _HandedNote extends StatelessWidget {
  const _HandedNote({super.key});

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    return Container(
      padding: const EdgeInsets.all(AppSpace.lg),
      decoration: BoxDecoration(
        color: tokens.successSoft,
        borderRadius: AppRadius.lgAll,
        border: Border.all(color: tokens.success.withValues(alpha: 0.4)),
      ),
      child: Row(
        children: [
          Icon(Icons.handshake_rounded, color: tokens.success, size: 32),
          const SizedBox(width: AppSpace.md),
          Expanded(
            child: Text('driver.deliver.handed_hint'.tr(), style: theme.textTheme.bodyLarge),
          ),
        ],
      ),
    );
  }
}

class _PhotoPicker extends StatelessWidget {
  const _PhotoPicker({super.key, required this.path, required this.busy, required this.onTake});

  final String? path;
  final bool busy;
  final VoidCallback onTake;

  @override
  Widget build(BuildContext context) {
    final tokens = AppTokens.of(context);
    final taken = path;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (taken != null) ...[
          ClipRRect(
            borderRadius: AppRadius.lgAll,
            child: SizedBox(
              height: 180,
              child: Image.file(
                File(taken),
                fit: BoxFit.cover,
                errorBuilder: (_, _, _) => ColoredBox(
                  color: tokens.surfaceSunken,
                  child: Icon(Icons.image_rounded, size: 48, color: tokens.textMuted),
                ),
              ),
            ),
          ),
          const SizedBox(height: AppSpace.md),
        ],
        AppButton(
          key: DeliverSheetKeys.photo,
          label: taken == null ? 'driver.deliver.take_photo'.tr() : 'driver.deliver.retake'.tr(),
          icon: Icons.photo_camera_rounded,
          variant: AppButtonVariant.secondary,
          size: AppButtonSize.large,
          expand: true,
          isLoading: busy,
          onPressed: onTake,
        ),
        const SizedBox(height: AppSpace.sm),
        Text(
          'driver.deliver.photo_online'.tr(),
          style: Theme.of(context).textTheme.bodySmall,
        ),
      ],
    );
  }
}
