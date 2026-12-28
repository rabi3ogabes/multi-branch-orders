import 'package:easy_localization/easy_localization.dart';

import '../data/models.dart';

/// A bare number or code ("840", "25A", "B-12", "G"): it needs a label. A
/// name ("Tahlia St", "Tower 2") reads by itself.
final _code = RegExp(
  r'^(?:\S{1,2}|[A-Za-z\u0621-\u064A]?[-/]?[0-9\u0660-\u0669]+[-/]?[0-9A-Za-z\u0621-\u064A\u0660-\u0669]{0,3})$',
);

/// [value] with its label when it is a number or a code, as written when it
/// is a name, null when it is empty.
String? addressPart(String key, String? value) {
  final text = value?.trim() ?? '';
  if (text.isEmpty) return null;
  return _code.hasMatch(text) ? 'driver.trip.$key'.tr(args: [text]) : text;
}

/// A zone or an area's name: "Zone 66", "Al Malqa".
String? zoneText(String? zone) => addressPart('zone', zone);

/// The way to the door: "Zone 66 · Street 840 · Building 25".
String addressPlace(StopAddress address) => [
  ?zoneText(address.zone),
  ?addressPart('street', address.line),
  ?addressPart('building', address.building),
].join(' · ');

/// Inside the building: "Floor 3 · Apartment 12".
String addressDoor(StopAddress address) => [
  ?addressPart('floor', address.floor),
  ?addressPart('apartment', address.apartment),
].join(' · ');
