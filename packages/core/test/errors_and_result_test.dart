import 'package:core/core.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

DioException _response(int status, Object? body, {Map<String, List<String>>? headers}) {
  final options = RequestOptions(path: '/x');
  return DioException.badResponse(
    statusCode: status,
    requestOptions: options,
    response: Response<Object?>(
      requestOptions: options,
      statusCode: status,
      data: body,
      headers: Headers.fromMap(headers ?? const {}),
    ),
  );
}

void main() {
  group('ErrorMapper', () {
    test('maps Laravel 422 with field errors', () {
      final failure = ErrorMapper.fromDio(
        _response(422, {
          'message': 'The phone field is required.',
          'errors': {
            'phone': ['The phone field is required.'],
            'otp': ['Invalid code.', 'Expired.'],
          },
        }),
      );
      expect(failure, isA<ValidationFailure>());
      final validation = failure as ValidationFailure;
      expect(validation.serverMessage, 'The phone field is required.');
      expect(validation.errorFor('otp'), 'Invalid code.');
      expect(validation.errorFor('missing'), isNull);
    });

    test('keeps the reason of a 422 refusal', () {
      final failure = ErrorMapper.fromDio(
        _response(422, {'reason': 'outside_zone', 'message': 'We don’t deliver to this address yet.'}),
      );
      expect(failure, isA<ValidationFailure>());
      final validation = failure as ValidationFailure;
      expect(validation.reason, 'outside_zone');
      expect(validation.serverMessage, 'We don’t deliver to this address yet.');
      expect((ErrorMapper.fromDio(_response(422, {'message': 'x'})) as ValidationFailure).reason, isNull);
    });

    test('maps auth, conflict and server statuses', () {
      expect(ErrorMapper.fromDio(_response(401, null)), isA<UnauthorizedFailure>());
      expect(ErrorMapper.fromDio(_response(403, null)), isA<ForbiddenFailure>());
      expect(ErrorMapper.fromDio(_response(409, {'message': 'Already accepted'})), isA<ConflictFailure>());
      final server = ErrorMapper.fromDio(_response(503, null));
      expect(server, isA<ServerFailure>());
      expect(server.isRetryable, isTrue);
    });

    test('reads Retry-After on 429', () {
      final failure = ErrorMapper.fromDio(
        _response(429, null, headers: {'retry-after': ['17']}),
      );
      expect((failure as RateLimitedFailure).retryAfter, const Duration(seconds: 17));
    });

    test('maps transport errors', () {
      final options = RequestOptions(path: '/x');
      expect(
        ErrorMapper.fromDio(DioException.connectionTimeout(timeout: Duration.zero, requestOptions: options)),
        isA<TimeoutFailure>(),
      );
      expect(
        ErrorMapper.fromDio(DioException.connectionError(requestOptions: options, reason: 'down')),
        isA<NetworkFailure>(),
      );
    });
  });

  group('Result', () {
    test('when / map / then', () async {
      const Result<int> ok = Success(2);
      const Result<int> bad = Failure(NetworkFailure());

      expect(ok.map((v) => v * 10).valueOrNull, 20);
      expect(bad.map((v) => v * 10).failureOrNull, isA<NetworkFailure>());
      expect(ok.when(success: (v) => 'v$v', failure: (_) => 'f'), 'v2');
      expect(bad.when(success: (v) => 'v$v', failure: (f) => f.messageKey), 'errors.network');

      final chained = await ok.then((v) async => Success('${v + 1}'));
      expect(chained.valueOrNull, '3');
    });
  });

  group('AppEnv', () {
    const env = AppEnv(
      flavor: Flavor.staging,
      apiBaseUrl: 'https://api.example.com/api/v1',
      reverbHost: 'ws.example.com',
      reverbPort: 443,
      reverbScheme: 'https',
      reverbAppKey: 'abc',
    );

    test('builds the Reverb socket URL', () {
      final uri = env.realtimeUri;
      expect(uri.scheme, 'wss');
      expect(uri.host, 'ws.example.com');
      expect(uri.path, '/app/abc');
      expect(uri.queryParameters['protocol'], '7');
    });

    test('derives the broadcasting auth endpoint', () {
      expect(env.broadcastAuthUri.toString(), 'https://api.example.com/api/broadcasting/auth');
    });
  });

  test('idempotency keys look like v4 UUIDs and are unique', () {
    final a = ApiClient.newIdempotencyKey();
    final b = ApiClient.newIdempotencyKey();
    expect(a, matches(RegExp(r'^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$')));
    expect(a, isNot(b));
  });
}
