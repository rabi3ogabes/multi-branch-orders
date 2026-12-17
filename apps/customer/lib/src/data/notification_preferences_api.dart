import 'package:core/core.dart';

import 'json.dart';
import 'models.dart';

/// The customer's notification preferences
/// (`GET` / `PUT /me/notification-preferences`).
///
/// Both methods throw an [AppFailure] when the call fails.
class NotificationPreferencesApi {
  const NotificationPreferencesApi(this._client);

  final ApiClient _client;

  static const _path = 'me/notification-preferences';

  Future<NotificationPreferences> load() async => _unwrap(
    await _client.get<NotificationPreferences>(
      _path,
      decode: (body) => NotificationPreferences.fromJson(dataObject(body)),
    ),
  );

  /// Sends only the changed booleans (see [NotificationSwitch.patch]) and
  /// returns the saved preferences, or null when the server answered
  /// without them.
  Future<NotificationPreferences?> save(Json patch) async => _unwrap(
    await _client.put<NotificationPreferences?>(
      _path,
      data: patch,
      decode: (body) {
        final data = jsonObjectOrNull(jsonObject(body)['data']);
        return data == null ? null : NotificationPreferences.fromJson(data);
      },
    ),
  );

  static T _unwrap<T>(Result<T> result) => switch (result) {
    Success(:final value) => value,
    Failure(:final failure) => throw failure,
  };
}
