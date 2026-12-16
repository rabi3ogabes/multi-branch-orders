import 'package:dio/dio.dart';

import '../../config/app_env.dart';

/// Sends standard headers. Laravel reads `Accept-Language` to localise
/// validation messages, and `X-App` / `X-App-Version` for version gating.
class HeadersInterceptor extends Interceptor {
  HeadersInterceptor({required this.identity, required this.language});

  final AppIdentity identity;

  /// Current UI language code (`ar` / `en`), read on every request.
  final String Function() language;

  @override
  void onRequest(RequestOptions options, RequestInterceptorHandler handler) {
    options.headers.addAll({
      Headers.acceptHeader: Headers.jsonContentType,
      'Accept-Language': language(),
      'X-App': identity.name,
      'X-App-Version': identity.version,
    });
    handler.next(options);
  }
}
