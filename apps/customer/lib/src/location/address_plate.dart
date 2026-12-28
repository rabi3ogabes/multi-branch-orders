import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:ui_kit/ui_kit.dart';

/// The blue of Qatar's building address plates.
const Color qatarPlateBlue = Color(0xFF15519E);

/// The three numbers every address in Qatar carries on its blue plate, with
/// the plate's own two-language labels. They read the same in every language
/// of the app, as on the wall.
enum PlateField {
  building('building', 'Building No.', 'رقم المبنى', 4),
  street('street', 'Street No.', 'رقم الشارع', 4),
  zone('zone', 'Zone No.', 'رقم المنطقة', 3);

  const PlateField(this.key, this.english, this.arabic, this.maxDigits);

  /// The address field it fills (`zone`, `street`, `building`).
  final String key;
  final String english;
  final String arabic;
  final int maxDigits;
}

/// A saved address's plate, small: zone, street and building in one row,
/// for a list of addresses.
class AddressPlate extends StatelessWidget {
  const AddressPlate({super.key, this.zone, this.street, this.building});

  final String? zone;
  final String? street;
  final String? building;

  @override
  Widget build(BuildContext context) {
    Widget cell(PlateField field, String? value) => Expanded(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(
            field.arabic,
            maxLines: 1,
            overflow: TextOverflow.fade,
            softWrap: false,
            style: const TextStyle(color: Color(0xCCFFFFFF), fontSize: 9, height: 1.1),
          ),
          const SizedBox(height: 1),
          Text(
            (value == null || value.isEmpty) ? '—' : value,
            maxLines: 1,
            style: const TextStyle(
              color: Colors.white,
              fontSize: 17,
              fontWeight: FontWeight.w800,
              height: 1.1,
              fontFeatures: [FontFeature.tabularFigures()],
            ),
          ),
          Text(
            field.english,
            maxLines: 1,
            overflow: TextOverflow.fade,
            softWrap: false,
            style: const TextStyle(color: Color(0xCCFFFFFF), fontSize: 8, letterSpacing: 0.3, height: 1.1),
          ),
        ],
      ),
    );

    return Semantics(
      label: '${PlateField.zone.english} ${zone ?? ''}, ${PlateField.street.english} ${street ?? ''}, '
          '${PlateField.building.english} ${building ?? ''}',
      excludeSemantics: true,
      child: Directionality(
        // A plate reads the same in Arabic and English: zone, street, building.
        textDirection: TextDirection.ltr,
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 260),
          child: _PlateFrame(
            dense: true,
            child: IntrinsicHeight(
              child: Row(
                children: [
                  cell(PlateField.zone, zone),
                  const _PlateRule.vertical(),
                  cell(PlateField.street, street),
                  const _PlateRule.vertical(),
                  cell(PlateField.building, building),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// The address form's plate: the customer types the numbers straight onto a
/// copy of the blue plate by their door, the building on top, street and
/// zone below, as the real one reads.
class AddressPlateForm extends StatefulWidget {
  const AddressPlateForm({super.key, required this.values, required this.onChanged});

  /// What is typed so far, by field key (`zone`, `street`, `building`).
  final Map<String, String> values;
  final void Function(String field, String value) onChanged;

  @override
  State<AddressPlateForm> createState() => _AddressPlateFormState();
}

class _AddressPlateFormState extends State<AddressPlateForm> {
  late final Map<PlateField, TextEditingController> _controllers = {
    for (final field in PlateField.values)
      field: TextEditingController(text: widget.values[field.key] ?? ''),
  };

  @override
  void dispose() {
    for (final controller in _controllers.values) {
      controller.dispose();
    }
    super.dispose();
  }

  static OutlineInputBorder _slot(double alpha, {double width = 1}) => OutlineInputBorder(
    borderRadius: BorderRadius.circular(10),
    borderSide: BorderSide(color: Colors.white.withValues(alpha: alpha), width: width),
  );

  Widget _number(PlateField field, {required double size}) => TextField(
    key: ValueKey('checkout.detail.${field.key}'),
    controller: _controllers[field],
    onChanged: (value) => widget.onChanged(field.key, value),
    keyboardType: TextInputType.number,
    textInputAction: TextInputAction.next,
    textAlign: TextAlign.center,
    cursorColor: Colors.white,
    inputFormatters: [
      const LatinDigitsFormatter(),
      FilteringTextInputFormatter.digitsOnly,
      LengthLimitingTextInputFormatter(field.maxDigits),
    ],
    style: TextStyle(
      color: Colors.white,
      fontSize: size,
      fontWeight: FontWeight.w800,
      height: 1.15,
      fontFeatures: const [FontFeature.tabularFigures()],
    ),
    // Slots of their own on the plate: a faint white outline that brightens
    // under the cursor, never the app's input colours.
    decoration: InputDecoration(
      isDense: true,
      filled: false,
      counterText: '',
      contentPadding: const EdgeInsets.symmetric(vertical: 6),
      hintText: '0' * field.maxDigits,
      hintStyle: TextStyle(
        color: Colors.white.withValues(alpha: 0.22),
        fontSize: size,
        fontWeight: FontWeight.w800,
      ),
      border: _slot(0.28),
      enabledBorder: _slot(0.28),
      focusedBorder: _slot(0.9, width: 1.6),
    ),
  );

  Widget _labels(PlateField field) => Column(
    children: [
      Text(
        field.arabic,
        maxLines: 1,
        overflow: TextOverflow.fade,
        softWrap: false,
        textDirection: TextDirection.rtl,
        style: const TextStyle(color: Color(0xE6FFFFFF), fontSize: 12, height: 1.2),
      ),
      Text(
        field.english.toUpperCase(),
        maxLines: 1,
        overflow: TextOverflow.fade,
        softWrap: false,
        style: const TextStyle(color: Color(0xBFFFFFFF), fontSize: 9.5, letterSpacing: 0.8, height: 1.2),
      ),
    ],
  );

  Widget _cell(PlateField field, {required double size}) => Semantics(
    label: '${field.english} · ${field.arabic}',
    textField: true,
    child: Padding(
      padding: const EdgeInsets.fromLTRB(12, 8, 12, 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        mainAxisSize: MainAxisSize.min,
        children: [
          ExcludeSemantics(child: _labels(field)),
          const SizedBox(height: 4),
          _number(field, size: size),
        ],
      ),
    ),
  );

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: TextDirection.ltr,
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 420),
        child: _PlateFrame(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              _cell(PlateField.building, size: 38),
              const _PlateRule.horizontal(),
              IntrinsicHeight(
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Expanded(child: _cell(PlateField.street, size: 28)),
                    const _PlateRule.vertical(),
                    Expanded(child: _cell(PlateField.zone, size: 28)),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// The plate itself: deep blue, a fine white rule set in from the edge, a
/// soft sheen across the top, as enamel catches the light.
class _PlateFrame extends StatelessWidget {
  const _PlateFrame({required this.child, this.dense = false});

  final Widget child;
  final bool dense;

  @override
  Widget build(BuildContext context) {
    final outer = dense ? 8.0 : 14.0;
    final inset = dense ? 2.5 : 4.0;
    return DecoratedBox(
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(outer),
        gradient: const LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
          colors: [Color(0xFF1C61B5), qatarPlateBlue, Color(0xFF103F80)],
          stops: [0, 0.55, 1],
        ),
        boxShadow: [
          BoxShadow(
            color: qatarPlateBlue.withValues(alpha: 0.28),
            blurRadius: dense ? 6 : 14,
            offset: Offset(0, dense ? 2 : 5),
          ),
        ],
      ),
      child: Padding(
        padding: EdgeInsets.all(inset),
        child: DecoratedBox(
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(outer - inset),
            border: Border.all(color: Colors.white.withValues(alpha: 0.92), width: dense ? 1 : 1.5),
          ),
          child: Padding(
            padding: EdgeInsets.symmetric(vertical: dense ? 3 : 0, horizontal: dense ? 2 : 0),
            child: child,
          ),
        ),
      ),
    );
  }
}

class _PlateRule extends StatelessWidget {
  const _PlateRule.vertical() : vertical = true;
  const _PlateRule.horizontal() : vertical = false;

  final bool vertical;

  @override
  Widget build(BuildContext context) {
    final color = Colors.white.withValues(alpha: 0.55);
    return vertical
        ? VerticalDivider(width: 1, thickness: 1, color: color)
        : Divider(height: 1, thickness: 1, color: color);
  }
}
