import '../data/models.dart';

/// Prep time the API accepts on accept (E4 `prep_minutes`).
const int kMinPrepMinutes = 1;
const int kMaxPrepMinutes = 120;

/// Used when the order has no AI prediction.
const int kDefaultPrepMinutes = 15;

/// The quick-adjust chips, in display order.
const List<int> kPrepChipDeltas = [-10, -5, 5, 10];

/// Keeps [minutes] inside 1–120.
int clampPrepMinutes(int minutes) {
  if (minutes < kMinPrepMinutes) return kMinPrepMinutes;
  if (minutes > kMaxPrepMinutes) return kMaxPrepMinutes;
  return minutes;
}

/// The AI's prediction for [order], or [kDefaultPrepMinutes], clamped.
int initialPrepMinutes(Order order) =>
    clampPrepMinutes(order.timing.predictedPrepMin ?? kDefaultPrepMinutes);

/// [current] moved by [delta], clamped.
int applyPrepDelta(int current, int delta) => clampPrepMinutes(current + delta);

/// False when the chip would do nothing (already at the limit).
bool canApplyPrepDelta(int current, int delta) => applyPrepDelta(current, delta) != current;

/// Chip label: `+5`, `−10` (a real minus sign reads better than a hyphen).
String prepDeltaLabel(int delta) => delta > 0 ? '+$delta' : '−${delta.abs()}';
