import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// Reads [listenable] inside a provider body and rebuilds the provider
/// whenever it changes. Bridges `ValueListenable`s (connectivity, realtime
/// state, the action queue) into plain Riverpod providers.
T watchListenable<T>(Ref ref, ValueListenable<T> listenable) {
  void onChange() => ref.invalidateSelf();
  listenable.addListener(onChange);
  ref.onDispose(() => listenable.removeListener(onChange));
  return listenable.value;
}
