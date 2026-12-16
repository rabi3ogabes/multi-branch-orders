import 'package:core/core.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:ui_kit/ui_kit.dart';

/// Maps the health check to what the launch screen shows.
///
/// After a retry Riverpod keeps the previous value while reloading, so
/// `isLoading` is checked first and the user sees "checking" again.
LaunchStatus launchStatusOf(AsyncValue<Result<HealthStatus>> health) {
  if (health.isLoading) return LaunchStatus.checking;
  return switch (health) {
    AsyncData(:final value) => value.when(
      success: (status) => status.ok ? LaunchStatus.ok : LaunchStatus.down,
      failure: (_) => LaunchStatus.down,
    ),
    AsyncError() => LaunchStatus.down,
    _ => LaunchStatus.checking,
  };
}
