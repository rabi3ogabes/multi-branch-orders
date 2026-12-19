/// The drive-thru car, everywhere it shows: the plate chip, the colour
/// swatches, the one-line summary, the form and the "Add a car" sheet.
library;

import 'dart:async';

import 'package:core/core.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:ui_kit/ui_kit.dart';

import '../data/customer_api.dart';
import '../data/models.dart';
import '../shared/failure_text.dart';
import '../shared/ltr.dart';
import '../shared/soft_section.dart';

/// Stable keys for tests.
abstract final class CarKeys {
  static const sheet = ValueKey('car.sheet');
  static const plate = ValueKey('car.plate');
  static const make = ValueKey('car.make');
  static const save = ValueKey('car.save');
  static const submit = ValueKey('car.submit');
  static ValueKey<String> color(CarColor color) => ValueKey('car.color.${color.name}');

  /// "My cars" on the account page.
  static const section = ValueKey('cars.section');
  static const add = ValueKey('cars.add');
  static const empty = ValueKey('cars.empty');
  static const confirmRemove = ValueKey('cars.remove.confirm');
  static ValueKey<String> car(int id) => ValueKey('cars.car.$id');
  static ValueKey<String> remove(int id) => ValueKey('cars.remove.$id');
}

/// The colours a car can be picked in, each with a swatch that reads like
/// car paint. The API stores the English name ([apiValue]); the app shows
/// it translated ([label]).
enum CarColor {
  white(Color(0xFFF7F7F4)),
  black(Color(0xFF1B1B1D)),
  silver(Color(0xFFC3C6CB)),
  grey(Color(0xFF7B8087)),
  red(Color(0xFFB3261E)),
  blue(Color(0xFF1F4B99)),
  green(Color(0xFF2D6A4A)),
  beige(Color(0xFFD8C6A2)),
  brown(Color(0xFF6B4A38)),
  gold(Color(0xFFC6A253));

  const CarColor(this.swatch);

  final Color swatch;

  /// `White`: what checkout and `/me/vehicles` send.
  String get apiValue => '${name[0].toUpperCase()}${name.substring(1)}';

  /// The colour's name in the UI language.
  String get label => 'customer.drive_thru.colors.$name'.tr();

  /// The colour named [value] in English, any case (`gray` too), or null.
  static CarColor? parse(String? value) {
    final key = value?.trim().toLowerCase();
    if (key == null || key.isEmpty) return null;
    if (key == 'gray') return grey;
    for (final color in values) {
      if (color.name == key) return color;
    }
    return null;
  }
}

/// The translated name of a colour the API stored, or the stored text when
/// it isn't one of [CarColor] (a colour typed elsewhere).
String carColorLabel(String color) => CarColor.parse(color)?.label ?? color.trim();

/// `White · Land Cruiser · 123456`: the car in words, for screen readers.
String carDescription(CarDetails car) => [
  if (car.color.trim().isNotEmpty) carColorLabel(car.color),
  ?car.make,
  if (car.plate.isNotEmpty) car.plate,
].join(' · ');

/// A plate as the server keeps it: trimmed, single spaces, in capitals.
String normalizePlate(String raw) => raw.trim().replaceAll(RegExp(r'\s+'), ' ').toUpperCase();

/// What the car form holds while the customer types.
@immutable
class CarInput {
  const CarInput({this.plate = '', this.color, this.make = ''});

  /// The form filled from [car], or empty.
  factory CarInput.of(CarDetails? car) => CarInput(
    plate: car?.plate ?? '',
    color: CarColor.parse(car?.color),
    make: car?.make ?? '',
  );

  final String plate;
  final CarColor? color;
  final String make;

  /// The car, once it has a plate and a colour; null before.
  CarDetails? get details {
    final plate = normalizePlate(this.plate);
    final color = this.color;
    if (plate.isEmpty || color == null) return null;
    final make = this.make.trim();
    return CarDetails(plate: plate, color: color.apiValue, make: make.isEmpty ? null : make);
  }
}

/// A car typed at checkout, and whether to keep it for next time.
@immutable
class CarDraft {
  const CarDraft({required this.car, required this.save});

  final CarDetails car;
  final bool save;
}

/// A plate in the Qatari style: white, a maroon band on the left and the
/// number in heavy tabular figures. Always laid out left to right.
class CarPlate extends StatelessWidget {
  const CarPlate({super.key, required this.plate, this.large = false});

  final String plate;
  final bool large;

  static const _ink = Color(0xFF161616);

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final radius = BorderRadius.circular(large ? 8 : 6);
    final style = (large ? theme.textTheme.titleMedium : theme.textTheme.labelLarge)?.copyWith(
      color: _ink,
      fontWeight: FontWeight.w800,
      letterSpacing: large ? 1.8 : 1.3,
      height: 1,
      fontFeatures: AppTypography.tabular,
    );
    return Ltr(
      child: Container(
        height: large ? 36 : 26,
        clipBehavior: Clip.antiAlias,
        decoration: BoxDecoration(color: Colors.white, borderRadius: radius),
        foregroundDecoration: BoxDecoration(
          borderRadius: radius,
          border: Border.all(color: _ink.withValues(alpha: 0.85), width: large ? 1.6 : 1.3),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Container(width: large ? 10 : 7, color: AppPalette.maroon),
            Padding(
              padding: EdgeInsets.symmetric(horizontal: large ? AppSpace.md : AppSpace.sm),
              child: Center(child: Text(plate, maxLines: 1, style: style)),
            ),
          ],
        ),
      ),
    );
  }
}

/// A round paint swatch with a soft sheen; a check on top when [checked].
class CarColorDot extends StatelessWidget {
  const CarColorDot({super.key, required this.swatch, this.size = 14, this.checked = false});

  final Color swatch;
  final double size;
  final bool checked;

  @override
  Widget build(BuildContext context) {
    final fresh = FreshStyle.of(context);
    final light = swatch.computeLuminance() > 0.55;
    return Container(
      width: size,
      height: size,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        gradient: LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: [
            Color.lerp(swatch, Colors.white, 0.28)!,
            swatch,
            Color.lerp(swatch, Colors.black, 0.12)!,
          ],
        ),
        border: Border.all(
          color: light ? fresh.sub.withValues(alpha: 0.4) : Colors.black.withValues(alpha: 0.12),
        ),
      ),
      child: checked
          ? Icon(
              Icons.check_rounded,
              size: size * 0.62,
              color: light ? Colors.black87 : Colors.white,
            )
          : null,
    );
  }
}

/// "[123456]  ● White · Land Cruiser": the plate, the colour and the make.
class CarSummary extends StatelessWidget {
  const CarSummary({super.key, required this.car, this.large = false});

  final CarDetails car;
  final bool large;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final fresh = FreshStyle.of(context);
    final color = car.color.trim();
    final swatch = CarColor.parse(color)?.swatch;
    final words = [if (color.isNotEmpty) carColorLabel(color), ?car.make].join(' · ');
    final style = (large ? theme.textTheme.bodyLarge : theme.textTheme.bodyMedium)?.copyWith(
      color: fresh.sub,
      fontWeight: FontWeight.w600,
    );
    return Semantics(
      label: carDescription(car),
      child: ExcludeSemantics(
        child: Wrap(
          spacing: AppSpace.md,
          runSpacing: AppSpace.xs,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            if (car.plate.isNotEmpty) CarPlate(plate: car.plate, large: large),
            if (words.isNotEmpty)
              Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  if (swatch != null) ...[
                    CarColorDot(swatch: swatch, size: large ? 16 : 14),
                    const SizedBox(width: AppSpace.xs),
                  ],
                  Flexible(
                    child: Text(
                      words,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: style,
                    ),
                  ),
                ],
              ),
          ],
        ),
      ),
    );
  }
}

/// One colour to pick: its swatch and name on a pill, outlined in the brand
/// colour when chosen.
class CarColorChip extends StatelessWidget {
  const CarColorChip({super.key, required this.color, required this.selected, required this.onTap});

  final CarColor color;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final primary = theme.colorScheme.primary;
    final fresh = FreshStyle.of(context);
    return Semantics(
      button: true,
      selected: selected,
      label: color.label,
      onTap: onTap,
      child: ExcludeSemantics(
        child: Material(
          color: selected ? primary.withValues(alpha: 0.08) : fresh.card,
          shape: StadiumBorder(
            side: BorderSide(color: selected ? primary : fresh.line, width: selected ? 1.6 : 1.1),
          ),
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            key: CarKeys.color(color),
            onTap: onTap,
            child: Padding(
              padding: const EdgeInsetsDirectional.fromSTEB(10, 10, AppSpace.lg, 10),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  CarColorDot(swatch: color.swatch, size: 24, checked: selected),
                  const SizedBox(width: AppSpace.sm),
                  Text(
                    color.label,
                    style: theme.textTheme.labelLarge?.copyWith(
                      color: fresh.ink,
                      fontWeight: selected ? FontWeight.w700 : FontWeight.w600,
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Upper-cases what is typed (plates are kept in capitals).
class _UpperCase extends TextInputFormatter {
  const _UpperCase();

  @override
  TextEditingValue formatEditUpdate(TextEditingValue oldValue, TextEditingValue newValue) {
    final upper = newValue.text.toUpperCase();
    // A letter that grows when upper-cased would move the cursor; keep it.
    if (upper.length != newValue.text.length) return newValue;
    return newValue.copyWith(text: upper);
  }
}

/// The car form: the plate (in capitals), the colour as swatches and the
/// make. Reports every change; [CarInput.details] is the car once complete.
class CarFields extends StatefulWidget {
  const CarFields({
    super.key,
    required this.onChanged,
    this.initial,
    this.plateError,
    this.autofocus = false,
  });

  final ValueChanged<CarInput> onChanged;

  /// Fills the form (editing a car typed before).
  final CarDetails? initial;

  /// The server's message for the plate (e.g. already saved).
  final String? plateError;
  final bool autofocus;

  @override
  State<CarFields> createState() => _CarFieldsState();
}

class _CarFieldsState extends State<CarFields> {
  late final _plate = TextEditingController(text: widget.initial?.plate ?? '');
  late final _make = TextEditingController(text: widget.initial?.make ?? '');
  late CarColor? _color = CarColor.parse(widget.initial?.color);

  @override
  void dispose() {
    _plate.dispose();
    _make.dispose();
    super.dispose();
  }

  void _emit() => widget.onChanged(CarInput(plate: _plate.text, color: _color, make: _make.text));

  void _pick(CarColor color) {
    setState(() => _color = color);
    _emit();
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        TextField(
          key: CarKeys.plate,
          controller: _plate,
          autofocus: widget.autofocus,
          maxLength: 15,
          autocorrect: false,
          enableSuggestions: false,
          textDirection: kLtr,
          textCapitalization: TextCapitalization.characters,
          textInputAction: TextInputAction.next,
          inputFormatters: const [_UpperCase()],
          style: theme.textTheme.titleMedium?.copyWith(
            fontWeight: FontWeight.w700,
            letterSpacing: 1.2,
            fontFeatures: AppTypography.tabular,
          ),
          decoration: InputDecoration(
            labelText: 'customer.drive_thru.plate'.tr(),
            hintText: 'customer.drive_thru.plate_hint'.tr(),
            errorText: widget.plateError,
            counterText: '',
            prefixIcon: const Icon(Icons.pin_outlined),
          ),
          onChanged: (_) => _emit(),
        ),
        const SizedBox(height: AppSpace.lg),
        Semantics(
          header: true,
          child: Text(
            'customer.drive_thru.color'.tr(),
            style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700),
          ),
        ),
        const SizedBox(height: AppSpace.sm),
        Wrap(
          spacing: AppSpace.sm,
          runSpacing: AppSpace.sm,
          children: [
            for (final color in CarColor.values)
              CarColorChip(color: color, selected: color == _color, onTap: () => _pick(color)),
          ],
        ),
        const SizedBox(height: AppSpace.lg),
        TextField(
          key: CarKeys.make,
          controller: _make,
          maxLength: 40,
          textCapitalization: TextCapitalization.words,
          textInputAction: TextInputAction.done,
          decoration: InputDecoration(
            labelText: 'customer.drive_thru.make'.tr(),
            hintText: 'customer.drive_thru.make_hint'.tr(),
            counterText: '',
            prefixIcon: const Icon(Icons.directions_car_outlined),
          ),
          onChanged: (_) => _emit(),
        ),
      ],
    );
  }
}

/// "Save this car for next time", on a soft tile.
class SaveCarSwitch extends StatelessWidget {
  const SaveCarSwitch({super.key, required this.value, required this.onChanged});

  final bool value;
  final ValueChanged<bool> onChanged;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    // Its own Material, so the tile's ink and background show on the tint.
    return Material(
      color: FreshStyle.of(context).tileHi,
      shape: const RoundedRectangleBorder(borderRadius: FreshStyle.cardRadius),
      clipBehavior: Clip.antiAlias,
      child: SwitchListTile.adaptive(
        key: CarKeys.save,
        contentPadding: const EdgeInsetsDirectional.only(start: AppSpace.md, end: AppSpace.sm),
        shape: const RoundedRectangleBorder(borderRadius: FreshStyle.cardRadius),
        value: value,
        onChanged: onChanged,
        secondary: const SoftIconDisc(icon: Icons.bookmark_add_outlined, size: 36),
        title: Text(
          'customer.drive_thru.save_car'.tr(),
          style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w600),
        ),
      ),
    );
  }
}

/// Checkout's "Add a car": the form and "Save this car for next time" (on
/// unless [save] says otherwise). Returns the car, or null when dismissed.
Future<CarDraft?> showCarSheet(BuildContext context, {CarDetails? initial, bool save = true}) =>
    showAppSheet<CarDraft>(
      context,
      builder: (_) => _CarSheet<CarDraft>(
        initial: initial,
        offerSave: true,
        initialSave: save,
        submitLabel: 'customer.drive_thru.use_car'.tr(),
        submit: (car, keep) async => CarDraft(car: car, save: keep),
      ),
    );

/// "My cars"' "Add a car": saves the car on the server and returns it, or
/// null when dismissed. A plate already saved shows under the plate.
Future<Vehicle?> showSaveCarSheet(BuildContext context, CustomerApi api) => showAppSheet<Vehicle>(
  context,
  builder: (_) => _CarSheet<Vehicle>(
    submitLabel: 'customer.drive_thru.save'.tr(),
    submit: (car, _) => api.addVehicle(car),
  ),
);

/// The "New car" sheet: a header with a live preview of the plate, the car
/// form and one button that stays off until the plate and colour are in.
class _CarSheet<T> extends StatefulWidget {
  const _CarSheet({
    required this.submitLabel,
    required this.submit,
    this.initial,
    this.offerSave = false,
    this.initialSave = true,
  });

  final String submitLabel;

  /// Turns the finished car into what the sheet pops with. An [AppFailure]
  /// keeps the sheet open with the message.
  final Future<T> Function(CarDetails car, bool save) submit;
  final CarDetails? initial;
  final bool offerSave;
  final bool initialSave;

  @override
  State<_CarSheet<T>> createState() => _CarSheetState<T>();
}

class _CarSheetState<T> extends State<_CarSheet<T>> {
  late CarInput _input = CarInput.of(widget.initial);
  late bool _save = widget.initialSave;
  bool _busy = false;
  String? _plateError;
  String? _error;

  Future<void> _submit() async {
    final car = _input.details;
    if (car == null || _busy) return;
    setState(() {
      _busy = true;
      _plateError = null;
      _error = null;
    });
    try {
      final result = await widget.submit(car, _save);
      if (!mounted) return;
      unawaited(AppHaptics.success());
      Navigator.of(context).pop(result);
    } on AppFailure catch (failure) {
      if (!mounted) return;
      final plate = failure is ValidationFailure ? failure.errorFor('plate') : null;
      setState(() {
        _busy = false;
        _plateError = plate;
        _error = plate == null ? failureText(failure) : null;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tokens = AppTokens.of(context);
    final still = MediaQuery.disableAnimationsOf(context);
    final error = _error;
    final preview = normalizePlate(_input.plate);
    return SingleChildScrollView(
      key: CarKeys.sheet,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              const SoftIconDisc(icon: Icons.directions_car_filled_rounded, size: 48),
              const SizedBox(width: AppSpace.md),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Semantics(
                      header: true,
                      child: Text(
                        'customer.drive_thru.new_car'.tr(),
                        style: theme.textTheme.headlineSmall?.copyWith(
                          fontWeight: FontWeight.w800,
                          letterSpacing: -0.4,
                        ),
                      ),
                    ),
                    Text(
                      'customer.drive_thru.car_hint'.tr(),
                      style: theme.textTheme.bodyMedium?.copyWith(color: tokens.textMuted),
                    ),
                  ],
                ),
              ),
            ],
          ),
          // The car as the window will see it, built while typing.
          AnimatedSize(
            duration: still ? Duration.zero : AppMotion.base,
            curve: AppMotion.standard,
            alignment: AlignmentDirectional.topStart,
            child: preview.isEmpty
                ? const SizedBox(width: double.infinity)
                : Padding(
                    padding: const EdgeInsets.only(top: AppSpace.lg),
                    child: Align(
                      alignment: AlignmentDirectional.centerStart,
                      child: CarSummary(
                        large: true,
                        car: CarDetails(
                          plate: preview,
                          color: _input.color?.apiValue ?? '',
                          make: _input.make.trim().isEmpty ? null : _input.make.trim(),
                        ),
                      ),
                    ),
                  ),
          ),
          const SizedBox(height: AppSpace.xl),
          CarFields(
            initial: widget.initial,
            autofocus: widget.initial == null,
            plateError: _plateError,
            onChanged: (input) => setState(() {
              _input = input;
              _plateError = null;
            }),
          ),
          if (widget.offerSave) ...[
            const SizedBox(height: AppSpace.lg),
            SaveCarSwitch(value: _save, onChanged: (value) => setState(() => _save = value)),
          ],
          if (error != null) ...[
            const SizedBox(height: AppSpace.md),
            Text(error, style: theme.textTheme.bodyMedium?.copyWith(color: tokens.danger)),
          ],
          const SizedBox(height: AppSpace.xl),
          AppButton(
            key: CarKeys.submit,
            label: widget.submitLabel,
            icon: Icons.check_rounded,
            size: AppButtonSize.large,
            expand: true,
            isLoading: _busy,
            onPressed: _input.details == null ? null : () => unawaited(_submit()),
          ),
        ],
      ),
    );
  }
}
