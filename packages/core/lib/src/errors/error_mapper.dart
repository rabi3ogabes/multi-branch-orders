import 'package:dio/dio.dart';

import 'app_failure.dart';

/// Turns transport errors into [AppFailure]s, following Laravel's JSON error
/// format: `{"message": "...", "errors": {"field": ["..."]}}`.
abstract final class ErrorMapper {
  static AppFailure fromDio(DioException e) {
    switch (e.type) {
      case DioExceptionType.connectionTimeout:
      case DioExceptionType.sendTimeout:
      case DioExceptionType.receiveTimeout:
      case DioExceptionType.transformTimeout:
        return const TimeoutFailure();
      case DioExceptionType.connectionError:
      case DioExceptionType.badCertificate:
        return const NetworkFailure();
      case DioExceptionType.cancel:
        return const CancelledFailure();
      case DioExceptionType.badResponse:
        return fromResponse(e.response);
      case DioExceptionType.unknown:
        return e.response != null ? fromResponse(e.response) : UnknownFailure(e.error ?? e, e.stackTrace);
    }
  }

  static AppFailure fromResponse(Response<Object?>? response) {
    final status = response?.statusCode ?? 0;
    final body = response?.data;
    final message = _message(body);

    return switch (status) {
      401 => UnauthorizedFailure(message),
      403 => ForbiddenFailure(message),
      404 => NotFoundFailure(message),
      409 => ConflictFailure(message),
      422 => ValidationFailure(message: message, fieldErrors: _fieldErrors(body), reason: _reason(body)),
      429 => RateLimitedFailure(
        message: message,
        retryAfter: _retryAfter(response?.headers.value('retry-after')),
      ),
      >= 500 => ServerFailure(status, message),
      _ => UnknownFailure('Unexpected HTTP $status: ${message ?? ''}'),
    };
  }

  static String? _message(Object? body) {
    if (body is Map<Object?, Object?> && body['message'] is String) {
      final text = (body['message'] as String).trim();
      return text.isEmpty ? null : text;
    }
    return null;
  }

  static String? _reason(Object? body) {
    if (body is Map<Object?, Object?> && body['reason'] is String) {
      final text = (body['reason'] as String).trim();
      return text.isEmpty ? null : text;
    }
    return null;
  }

  static Map<String, List<String>> _fieldErrors(Object? body) {
    if (body is! Map<Object?, Object?>) return const {};
    final raw = body['errors'];
    if (raw is! Map<Object?, Object?>) return const {};
    return {
      for (final entry in raw.entries)
        entry.key.toString(): switch (entry.value) {
          final List<Object?> list => [for (final item in list) item.toString()],
          final Object? single => [single.toString()],
        },
    };
  }

  static Duration? _retryAfter(String? header) {
    final seconds = int.tryParse(header ?? '');
    return seconds == null ? null : Duration(seconds: seconds);
  }
}
