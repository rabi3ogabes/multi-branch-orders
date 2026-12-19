/// Small, explicit JSON readers shared by every model.
///
/// The API is the source of truth, but a customer browser must never crash on
/// a missing optional field, so optional values fall back instead of
/// throwing. Required identifiers (ids, codes) still throw via [reqInt] and
/// [reqString]: the API layer turns that into an `UnknownFailure`.
library;

typedef Json = Map<String, Object?>;

/// The object at [value], or an empty map when it is missing or not an object.
/// PHP encodes an empty array as `[]`, so a list is read as an empty object.
Json jsonObject(Object? value) => value is Map<String, Object?> ? value : const {};

/// The object at [value], or null when it is missing or not an object.
Json? jsonObjectOrNull(Object? value) => value is Map<String, Object?> ? value : null;

/// Every object in the list at [value]. Non-object entries are skipped.
List<Json> jsonList(Object? value) {
  if (value is! List<Object?>) return const [];
  return [
    for (final item in value)
      if (item is Map<String, Object?>) item,
  ];
}

/// The raw list at [value], or an empty list.
List<Object?> jsonValues(Object? value) => value is List<Object?> ? value : const [];

/// `{"data": ...}` envelope used by every Laravel API Resource.
Json dataObject(Object? body) => jsonObject(jsonObject(body)['data']);

/// `{"data": [...]}` envelope used by resource collections.
List<Json> dataList(Object? body) => jsonList(jsonObject(body)['data']);

int reqInt(Json json, String key) {
  final value = json[key];
  if (value is num) return value.toInt();
  if (value is String) {
    final parsed = int.tryParse(value);
    if (parsed != null) return parsed;
  }
  throw FormatException('Expected an integer at "$key"', value);
}

String reqString(Json json, String key) {
  final value = json[key];
  if (value is String) return value;
  if (value is num) return value.toString();
  throw FormatException('Expected a string at "$key"', value);
}

int? optInt(Object? value) {
  if (value is num) return value.toInt();
  if (value is String) return int.tryParse(value);
  return null;
}

int intOr(Object? value, [int fallback = 0]) => optInt(value) ?? fallback;

double? optDouble(Object? value) {
  if (value is num) return value.toDouble();
  if (value is String) return double.tryParse(value);
  return null;
}

double doubleOr(Object? value, [double fallback = 0]) => optDouble(value) ?? fallback;

String? optString(Object? value) {
  if (value is String) return value;
  if (value is num) return value.toString();
  return null;
}

String stringOr(Object? value, [String fallback = '']) => optString(value) ?? fallback;

/// Non-empty trimmed text, or null.
String? optText(Object? value) {
  final text = optString(value)?.trim();
  return (text == null || text.isEmpty) ? null : text;
}

bool boolOr(Object? value, [bool fallback = false]) {
  if (value is bool) return value;
  if (value is num) return value != 0;
  if (value is String) return value == 'true' || value == '1';
  return fallback;
}

/// ISO 8601 timestamp as UTC, or null.
DateTime? optDateTime(Object? value) {
  if (value is! String || value.isEmpty) return null;
  return DateTime.tryParse(value)?.toUtc();
}

/// [time] in UTC to the second, as the API writes it:
/// `2026-12-20T12:30:00Z`.
String isoUtc(DateTime time) {
  final utc = time.toUtc();
  String two(int value) => value.toString().padLeft(2, '0');
  return '${formatApiDate(utc)}T${two(utc.hour)}:${two(utc.minute)}:${two(utc.second)}Z';
}

/// `YYYY-MM-DD` for date query parameters.
String formatApiDate(DateTime date) {
  final y = date.year.toString().padLeft(4, '0');
  final m = date.month.toString().padLeft(2, '0');
  final d = date.day.toString().padLeft(2, '0');
  return '$y-$m-$d';
}
