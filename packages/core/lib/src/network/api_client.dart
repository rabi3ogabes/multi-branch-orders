import 'dart:math' as math;

import 'package:dio/dio.dart';

import '../auth/token_storage.dart';
import '../config/app_env.dart';
import '../errors/app_failure.dart';
import '../errors/error_mapper.dart';
import '../result/result.dart';
import 'interceptors/auth_interceptor.dart';
import 'interceptors/headers_interceptor.dart';
import 'interceptors/retry_interceptor.dart';

/// Converts decoded JSON into a model. Throwing here (bad shape) becomes an
/// [UnknownFailure]. It never crashes the UI.
typedef FromJson<T> = T Function(Object? json);

/// Typed HTTP client for the Laravel API. Every method returns a [Result].
class ApiClient {
  ApiClient(this.dio);

  factory ApiClient.create({
    required AppEnv env,
    required AppIdentity identity,
    required TokenStorage tokens,
    void Function()? onUnauthorized,
  }) {
    final dio = Dio(
      BaseOptions(
        baseUrl: env.apiBaseUrl.endsWith('/') ? env.apiBaseUrl : '${env.apiBaseUrl}/',
        connectTimeout: const Duration(seconds: 10),
        sendTimeout: const Duration(seconds: 20),
        receiveTimeout: const Duration(seconds: 20),
        contentType: Headers.jsonContentType,
        responseType: ResponseType.json,
      ),
    );
    final client = ApiClient(dio);
    dio.interceptors.addAll([
      HeadersInterceptor(identity: identity, language: () => client.language),
      AuthInterceptor(tokens: tokens, onUnauthorized: onUnauthorized),
      RetryInterceptor(dio: dio),
    ]);
    return client;
  }

  final Dio dio;

  /// UI language sent as Accept-Language. Apps update it when the locale changes.
  String language = 'en';

  Future<Result<T>> get<T>(
    String path, {
    required FromJson<T> decode,
    Map<String, Object?>? query,
    bool auth = true,
    CancelToken? cancelToken,
  }) => _send(
    () => dio.get<Object?>(
      _p(path),
      queryParameters: query,
      options: _options(auth: auth),
      cancelToken: cancelToken,
    ),
    decode,
  );

  /// For POST calls that create or change state, pass [idempotencyKey]
  /// (see [newIdempotencyKey]). The call is then safe to retry, and a
  /// double tap can't create two orders.
  Future<Result<T>> post<T>(
    String path, {
    required FromJson<T> decode,
    Object? data,
    String? idempotencyKey,
    bool auth = true,
    CancelToken? cancelToken,
  }) => _send(
    () => dio.post<Object?>(
      _p(path),
      data: data,
      options: _options(auth: auth, idempotencyKey: idempotencyKey),
      cancelToken: cancelToken,
    ),
    decode,
  );

  Future<Result<T>> put<T>(
    String path, {
    required FromJson<T> decode,
    Object? data,
    CancelToken? cancelToken,
  }) => _send(
    () => dio.put<Object?>(_p(path), data: data, options: _options(), cancelToken: cancelToken),
    decode,
  );

  Future<Result<T>> patch<T>(
    String path, {
    required FromJson<T> decode,
    Object? data,
    String? idempotencyKey,
    CancelToken? cancelToken,
  }) => _send(
    () => dio.patch<Object?>(
      _p(path),
      data: data,
      options: _options(idempotencyKey: idempotencyKey),
      cancelToken: cancelToken,
    ),
    decode,
  );

  Future<Result<T>> delete<T>(
    String path, {
    required FromJson<T> decode,
    Object? data,
    CancelToken? cancelToken,
  }) => _send(
    () => dio.delete<Object?>(_p(path), data: data, options: _options(), cancelToken: cancelToken),
    decode,
  );

  /// Laravel API Resources wrap payloads in `{"data": ...}`.
  static Map<String, Object?> unwrapData(Object? json) {
    final map = json! as Map<String, Object?>;
    return map['data']! as Map<String, Object?>;
  }

  /// Random 128-bit key, formatted like a v4 UUID.
  static String newIdempotencyKey([math.Random? random]) {
    final r = random ?? math.Random.secure();
    final bytes = List<int>.generate(16, (_) => r.nextInt(256));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    final hex = bytes.map((b) => b.toRadixString(16).padLeft(2, '0')).join();
    return '${hex.substring(0, 8)}-${hex.substring(8, 12)}-${hex.substring(12, 16)}-'
        '${hex.substring(16, 20)}-${hex.substring(20)}';
  }

  /// Relative paths keep the `/api/v1/` prefix from the base URL.
  static String _p(String path) => path.startsWith('/') ? path.substring(1) : path;

  static Options _options({bool auth = true, String? idempotencyKey}) => Options(
    extra: {AuthInterceptor.skipAuth: !auth},
    headers: {RetryInterceptor.idempotencyHeader: ?idempotencyKey},
  );

  Future<Result<T>> _send<T>(
    Future<Response<Object?>> Function() call,
    FromJson<T> decode,
  ) async {
    try {
      final response = await call();
      return Success(decode(response.data));
    } on DioException catch (e) {
      return Failure(ErrorMapper.fromDio(e));
    } on Object catch (e, stack) {
      return Failure(UnknownFailure(e, stack));
    }
  }
}
