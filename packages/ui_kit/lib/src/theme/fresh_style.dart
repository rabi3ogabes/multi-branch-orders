import 'package:flutter/material.dart';

import '../tokens/app_colors.dart';

/// The customer app's "fresh" look: warm off-white pages, cards lifted by a
/// soft shadow instead of a border, pill buttons and chips. Present only in
/// themes built with `fresh: true`; other apps get null from [maybeOf].
@immutable
class FreshStyle extends ThemeExtension<FreshStyle> {
  const FreshStyle({
    required this.page,
    required this.card,
    required this.tile,
    required this.tileHi,
    required this.field,
    required this.line,
    required this.ink,
    required this.sub,
    required this.star,
    required this.cardShadow,
    required this.floatShadow,
  });

  /// The page behind everything.
  final Color page;

  /// Lifted surfaces: cards, sheets, the nav bar.
  final Color card;

  /// Quiet fills: category tiles, round buttons, image placeholders.
  final Color tile;
  final Color tileHi;

  /// Text fields and the search bar.
  final Color field;

  /// Hairlines between rows.
  final Color line;
  final Color ink;

  /// Secondary text.
  final Color sub;

  /// Rating stars.
  final Color star;

  /// Resting cards.
  final List<BoxShadow> cardShadow;

  /// Floating bars and pressed-up surfaces.
  final List<BoxShadow> floatShadow;

  static const BorderRadius cardRadius = BorderRadius.all(Radius.circular(20));
  static const BorderRadius thumbRadius = BorderRadius.all(Radius.circular(14));
  static const BorderRadius pill = BorderRadius.all(Radius.circular(999));

  static FreshStyle? maybeOf(BuildContext context) => Theme.of(context).extension<FreshStyle>();

  /// The fresh style, or the light one when the theme has none (other apps).
  static FreshStyle of(BuildContext context) => maybeOf(context) ?? light;

  static const FreshStyle light = FreshStyle(
    page: Color(0xFFF6F4F3),
    card: Color(0xFFFFFFFF),
    tile: Color(0xFFEEEBEA),
    tileHi: Color(0xFFF3F1F0),
    field: Color(0xFFFFFFFF),
    line: Color(0xFFE7E3E2),
    ink: Color(0xFF121212),
    sub: Color(0xFF5E5C61),
    star: Color(0xFFF7A928),
    cardShadow: [
      BoxShadow(color: Color(0x12301A10), blurRadius: 18, offset: Offset(0, 6)),
      BoxShadow(color: Color(0x0A000000), blurRadius: 3, offset: Offset(0, 1)),
    ],
    floatShadow: [
      BoxShadow(color: Color(0x24301A10), blurRadius: 28, offset: Offset(0, 12)),
      BoxShadow(color: Color(0x0F000000), blurRadius: 6, offset: Offset(0, 2)),
    ],
  );

  static const FreshStyle dark = FreshStyle(
    page: AppPalette.ink950,
    card: AppPalette.ink850,
    tile: AppPalette.ink800,
    tileHi: AppPalette.ink850,
    field: AppPalette.ink850,
    line: AppPalette.ink700,
    ink: AppPalette.ink50,
    sub: AppPalette.ink400,
    star: Color(0xFFF7B548),
    cardShadow: [BoxShadow(color: Color(0x66000000), blurRadius: 18, offset: Offset(0, 6))],
    floatShadow: [BoxShadow(color: Color(0x80000000), blurRadius: 28, offset: Offset(0, 12))],
  );

  @override
  FreshStyle copyWith({
    Color? page,
    Color? card,
    Color? tile,
    Color? tileHi,
    Color? field,
    Color? line,
    Color? ink,
    Color? sub,
    Color? star,
    List<BoxShadow>? cardShadow,
    List<BoxShadow>? floatShadow,
  }) {
    return FreshStyle(
      page: page ?? this.page,
      card: card ?? this.card,
      tile: tile ?? this.tile,
      tileHi: tileHi ?? this.tileHi,
      field: field ?? this.field,
      line: line ?? this.line,
      ink: ink ?? this.ink,
      sub: sub ?? this.sub,
      star: star ?? this.star,
      cardShadow: cardShadow ?? this.cardShadow,
      floatShadow: floatShadow ?? this.floatShadow,
    );
  }

  @override
  FreshStyle lerp(ThemeExtension<FreshStyle>? other, double t) {
    if (other is! FreshStyle) return this;
    Color l(Color a, Color b) => Color.lerp(a, b, t)!;
    return FreshStyle(
      page: l(page, other.page),
      card: l(card, other.card),
      tile: l(tile, other.tile),
      tileHi: l(tileHi, other.tileHi),
      field: l(field, other.field),
      line: l(line, other.line),
      ink: l(ink, other.ink),
      sub: l(sub, other.sub),
      star: l(star, other.star),
      cardShadow: BoxShadow.lerpList(cardShadow, other.cardShadow, t) ?? cardShadow,
      floatShadow: BoxShadow.lerpList(floatShadow, other.floatShadow, t) ?? floatShadow,
    );
  }
}
