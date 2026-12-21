/// Every way a call can fail, as one closed set.
///
/// The UI switches on the type and shows the localised [messageKey]. It
/// never shows raw exception text.
sealed class AppFailure implements Exception {
  const AppFailure([this.serverMessage]);

  /// Message from the API, if it sent one (already localised by the backend
  /// using Accept-Language).
  final String? serverMessage;

  /// Translation key for a generic, friendly message.
  String get messageKey;

  /// Whether retrying the same request can succeed.
  bool get isRetryable => false;

  @override
  String toString() => '$runtimeType(${serverMessage ?? messageKey})';
}

final class NetworkFailure extends AppFailure {
  const NetworkFailure();
  @override
  String get messageKey => 'errors.network';
  @override
  bool get isRetryable => true;
}

final class TimeoutFailure extends AppFailure {
  const TimeoutFailure();
  @override
  String get messageKey => 'errors.timeout';
  @override
  bool get isRetryable => true;
}

final class CancelledFailure extends AppFailure {
  const CancelledFailure();
  @override
  String get messageKey => 'errors.cancelled';
}

/// Token missing, expired or revoked. The session layer signs the user out.
final class UnauthorizedFailure extends AppFailure {
  const UnauthorizedFailure([super.serverMessage]);
  @override
  String get messageKey => 'errors.unauthorized';
}

final class ForbiddenFailure extends AppFailure {
  const ForbiddenFailure([super.serverMessage]);
  @override
  String get messageKey => 'errors.forbidden';
}

final class NotFoundFailure extends AppFailure {
  const NotFoundFailure([super.serverMessage]);
  @override
  String get messageKey => 'errors.not_found';
}

/// A conflict in business rules, e.g. "Order was already accepted".
final class ConflictFailure extends AppFailure {
  const ConflictFailure([super.serverMessage]);
  @override
  String get messageKey => 'errors.conflict';
}

/// Laravel 422: field-level validation errors, or a refusal with a
/// machine-readable [reason] (e.g. `outside_zone` when nobody delivers there).
final class ValidationFailure extends AppFailure {
  const ValidationFailure({String? message, this.fieldErrors = const {}, this.reason})
    : super(message);

  final Map<String, List<String>> fieldErrors;

  /// The API's `reason`, when it sent one.
  final String? reason;

  /// First error for a field, ready to show under an input.
  String? errorFor(String field) {
    final errors = fieldErrors[field];
    return (errors == null || errors.isEmpty) ? null : errors.first;
  }

  @override
  String get messageKey => 'errors.validation';
}

final class RateLimitedFailure extends AppFailure {
  const RateLimitedFailure({this.retryAfter, String? message}) : super(message);
  final Duration? retryAfter;
  @override
  String get messageKey => 'errors.rate_limited';
  @override
  bool get isRetryable => true;
}

final class ServerFailure extends AppFailure {
  const ServerFailure(this.statusCode, [super.serverMessage]);
  final int statusCode;
  @override
  String get messageKey => 'errors.server';
  @override
  bool get isRetryable => statusCode >= 502 && statusCode <= 504;
}

/// Anything unexpected, including JSON that doesn't match the model.
final class UnknownFailure extends AppFailure {
  const UnknownFailure(this.error, [this.stackTrace]);
  final Object error;
  final StackTrace? stackTrace;
  @override
  String get messageKey => 'errors.unknown';
}
