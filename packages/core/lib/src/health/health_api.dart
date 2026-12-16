import '../network/api_client.dart';
import '../result/result.dart';

/// `GET /health` response: overall status plus per-dependency checks.
class HealthStatus {
  const HealthStatus({required this.ok, required this.version, required this.checks});

  factory HealthStatus.fromJson(Object? json) {
    final map = json! as Map<String, Object?>;
    final checks = (map['checks'] as Map<String, Object?>? ?? const {}).map(
      (key, value) => MapEntry(key, value == 'ok'),
    );
    return HealthStatus(
      ok: map['status'] == 'ok',
      version: map['version'] as String? ?? 'unknown',
      checks: checks,
    );
  }

  final bool ok;
  final String version;

  /// e.g. `{database: true, cache: true}`.
  final Map<String, bool> checks;
}

class HealthApi {
  const HealthApi(this._client);
  final ApiClient _client;

  Future<Result<HealthStatus>> check() =>
      _client.get('health', decode: HealthStatus.fromJson, auth: false);
}
