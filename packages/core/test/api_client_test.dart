import 'dart:convert';
import 'dart:typed_data';

import 'package:core/core.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

/// Answers from a queue of canned outcomes and records every request.
class _ScriptedAdapter implements HttpClientAdapter {
  _ScriptedAdapter(this.script);

  /// Each entry is either an int status code with JSON body or a DioExceptionType to throw.
  final List<Object> script;
  final List<RequestOptions> requests = [];

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<Uint8List>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    requests.add(options);
    final next = script.removeAt(0);
    if (next is DioExceptionType) {
      throw DioException(requestOptions: options, type: next);
    }
    final (status, body) = next as (int, Object?);
    return ResponseBody.fromString(
      jsonEncode(body),
      status,
      headers: {
        Headers.contentTypeHeader: [Headers.jsonContentType],
      },
    );
  }

  @override
  void close({bool force = false}) {}
}

ApiClient _client(_ScriptedAdapter adapter, {TokenStorage? tokens, void Function()? onUnauthorized}) {
  final dio = Dio(BaseOptions(baseUrl: 'https://api.test/api/v1/'))..httpClientAdapter = adapter;
  dio.interceptors.addAll([
    HeadersInterceptor(
      identity: const AppIdentity(name: 'driver', version: '1.2.3'),
      language: () => 'ar',
    ),
    AuthInterceptor(tokens: tokens ?? InMemoryTokenStorage('tok'), onUnauthorized: onUnauthorized),
    RetryInterceptor(dio: dio, sleep: (_) async {}),
  ]);
  return ApiClient(dio);
}

void main() {
  test('sends auth and app headers and decodes the payload', () async {
    final adapter = _ScriptedAdapter([
      (200, {'data': {'id': 7}}),
    ]);
    final result = await _client(adapter).get(
      'orders/7',
      decode: (json) => ApiClient.unwrapData(json)['id'],
    );

    expect(result.valueOrNull, 7);
    final headers = adapter.requests.single.headers;
    expect(headers['Authorization'], 'Bearer tok');
    expect(headers['Accept-Language'], 'ar');
    expect(headers['X-App'], 'driver');
    expect(headers['X-App-Version'], '1.2.3');
  });

  test('retries idempotent requests on transient errors', () async {
    final adapter = _ScriptedAdapter([
      DioExceptionType.connectionError,
      (503, {'message': 'busy'}),
      (200, {'ok': true}),
    ]);
    final result = await _client(adapter).get('menu', decode: (json) => json);
    expect(result.isSuccess, isTrue);
    expect(adapter.requests, hasLength(3));
  });

  test('never retries a POST without an idempotency key', () async {
    final adapter = _ScriptedAdapter([DioExceptionType.connectionError]);
    final result = await _client(adapter).post('orders', decode: (json) => json, data: {'a': 1});
    expect(result.failureOrNull, isA<NetworkFailure>());
    expect(adapter.requests, hasLength(1));
  });

  test('retries a POST that carries an idempotency key', () async {
    final adapter = _ScriptedAdapter([
      DioExceptionType.connectionError,
      (201, {'ok': true}),
    ]);
    final result = await _client(adapter).post(
      'orders',
      decode: (json) => json,
      data: {'a': 1},
      idempotencyKey: ApiClient.newIdempotencyKey(),
    );
    expect(result.isSuccess, isTrue);
    expect(adapter.requests, hasLength(2));
  });

  test('clears the token and notifies on 401', () async {
    final tokens = InMemoryTokenStorage('expired');
    var notified = 0;
    final adapter = _ScriptedAdapter([
      (401, {'message': 'Unauthenticated.'}),
    ]);
    final result = await _client(adapter, tokens: tokens, onUnauthorized: () => notified++)
        .get('me', decode: (json) => json);

    expect(result.failureOrNull, isA<UnauthorizedFailure>());
    expect(await tokens.read(), isNull);
    expect(notified, 1);
  });

  test('a decoder that throws becomes an UnknownFailure', () async {
    final adapter = _ScriptedAdapter([
      (200, {'unexpected': true}),
    ]);
    final result = await _client(adapter).get('x', decode: ApiClient.unwrapData);
    expect(result.failureOrNull, isA<UnknownFailure>());
  });
}
