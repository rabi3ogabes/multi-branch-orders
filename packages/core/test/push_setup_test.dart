import 'package:core/core.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('push stays off while the server says so', () {
    expect(PushConfig.fromJson({'data': {'enabled': false}}), isNull);
    expect(PushConfig.fromJson(null), isNull);
    expect(PushConfig.fromJson('nope'), isNull);
  });

  test('starts Firebase with the values the admin saved', () {
    final config = PushConfig.fromJson({
      'data': {
        'enabled': true,
        'api_key': 'AIza-web',
        'app_id': '1:123456789:android:def',
        'sender_id': '123456789',
        'project_id': 'sufra-prod',
        'vapid_key': '',
      },
    });

    expect(config, isNotNull);
    final options = config!.options;
    expect(options.apiKey, 'AIza-web');
    expect(options.appId, '1:123456789:android:def');
    expect(options.messagingSenderId, '123456789');
    expect(options.projectId, 'sufra-prod');
    expect(config.vapidKey, isEmpty);
  });

  test('a missing value keeps push off', () {
    final config = PushConfig.fromJson({
      'data': {'enabled': true, 'api_key': 'k', 'app_id': '', 'sender_id': '1', 'project_id': 'p'},
    });
    expect(config, isNull);
  });
}
