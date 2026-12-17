import 'package:customer/src/data/json.dart';
import 'package:customer/src/data/marketing_api.dart';

/// A [MarketingApi] that records every call in [calls]
/// (`save`, `clear`, `open:{token}`) and the saved bodies in [saved].
class FakeMarketingApi implements MarketingApi {
  final calls = <String>[];
  final saved = <Json>[];

  /// When set, every call throws it (after being recorded).
  Object? error;

  @override
  Future<void> saveCart(Json snapshot) async {
    calls.add('save');
    saved.add(snapshot);
    _maybeThrow();
  }

  @override
  Future<void> clearCart() async {
    calls.add('clear');
    _maybeThrow();
  }

  @override
  Future<void> trackOpen(String token) async {
    calls.add('open:$token');
    _maybeThrow();
  }

  void _maybeThrow() {
    final value = error;
    if (value != null) throw value;
  }
}
