import 'package:core/core.dart';

import 'src/app.dart';

const _identity = AppIdentity(name: 'restaurant', version: '0.1.0');

Future<void> main() async {
  await bootstrap(identity: _identity, app: () => const RestaurantApp());
}
