import 'package:dio/dio.dart';

import '../../auth/token_storage.dart';

/// Attaches the Sanctum bearer token. On 401 it clears the stored token and
/// calls [onUnauthorized] once, so the app can route to login.
class AuthInterceptor extends Interceptor {
  AuthInterceptor({required this.tokens, this.onUnauthorized});

  /// Set `extra: {AuthInterceptor.skipAuth: true}` on public calls (OTP request, health).
  static const skipAuth = 'skip_auth';

  final TokenStorage tokens;
  final void Function()? onUnauthorized;

  @override
  Future<void> onRequest(
    RequestOptions options,
    RequestInterceptorHandler handler,
  ) async {
    if (options.extra[skipAuth] != true) {
      final token = await tokens.read();
      if (token != null && token.isNotEmpty) {
        options.headers['Authorization'] = 'Bearer $token';
      }
    }
    handler.next(options);
  }

  @override
  Future<void> onError(DioException err, ErrorInterceptorHandler handler) async {
    final hadToken = err.requestOptions.headers.containsKey('Authorization');
    if (err.response?.statusCode == 401 && hadToken) {
      await tokens.clear();
      onUnauthorized?.call();
    }
    handler.next(err);
  }
}
