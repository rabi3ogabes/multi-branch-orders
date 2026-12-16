import 'dart:math' as math;

import 'package:dio/dio.dart';

/// Retries transient failures with exponential backoff and jitter.
///
/// A request is only retried when repeating it is safe: idempotent HTTP
/// methods, or any request with an `Idempotency-Key` header (the backend
/// de-duplicates those). A double "accept order" can never happen.
class RetryInterceptor extends Interceptor {
  RetryInterceptor({
    required this.dio,
    this.maxRetries = 3,
    this.baseDelay = const Duration(milliseconds: 400),
    Future<void> Function(Duration delay)? sleep,
    math.Random? random,
  }) : _sleep = sleep ?? Future<void>.delayed,
       _random = random ?? math.Random();

  static const idempotencyHeader = 'Idempotency-Key';
  static const _attemptKey = 'retry_attempt';
  static const _safeMethods = {'GET', 'HEAD', 'OPTIONS', 'PUT', 'DELETE'};
  static const _retryStatus = {502, 503, 504};

  final Dio dio;
  final int maxRetries;
  final Duration baseDelay;
  final Future<void> Function(Duration delay) _sleep;
  final math.Random _random;

  @override
  Future<void> onError(DioException err, ErrorInterceptorHandler handler) async {
    final options = err.requestOptions;
    final attempt = (options.extra[_attemptKey] as int?) ?? 0;

    if (attempt >= maxRetries || !_isTransient(err) || !_isSafe(options)) {
      handler.next(err);
      return;
    }

    await _sleep(delayFor(attempt));
    options.extra[_attemptKey] = attempt + 1;

    try {
      final response = await dio.fetch<Object?>(options);
      handler.resolve(response);
    } on DioException catch (retryError) {
      handler.next(retryError);
    }
  }

  /// 400ms, 800ms, 1.6s… plus up to 25% jitter, so clients don't retry in sync.
  Duration delayFor(int attempt) {
    final base = baseDelay.inMilliseconds * math.pow(2, attempt);
    final jitter = base * 0.25 * _random.nextDouble();
    return Duration(milliseconds: (base + jitter).round());
  }

  bool _isTransient(DioException err) => switch (err.type) {
    DioExceptionType.connectionTimeout ||
    DioExceptionType.receiveTimeout ||
    DioExceptionType.sendTimeout ||
    DioExceptionType.connectionError => true,
    DioExceptionType.badResponse => _retryStatus.contains(err.response?.statusCode),
    _ => false,
  };

  bool _isSafe(RequestOptions options) =>
      _safeMethods.contains(options.method.toUpperCase()) ||
      options.headers.containsKey(idempotencyHeader);
}
