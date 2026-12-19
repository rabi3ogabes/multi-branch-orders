import 'package:flutter/foundation.dart';

import '../json.dart';

/// Stamp cards: "order N times, get a treat". Each card's progress, and the
/// codes the customer earned by filling cards.
@immutable
class StampWallet {
  const StampWallet({required this.cards, required this.codes});

  factory StampWallet.fromJson(Json json) => StampWallet(
    cards: [for (final c in jsonList(json['cards'])) StampCard.fromJson(c)],
    codes: [for (final c in jsonList(json['codes'])) StampCode.fromJson(c)],
  );

  final List<StampCard> cards;
  final List<StampCode> codes;

  bool get isEmpty => cards.isEmpty && codes.isEmpty;
}

/// One card: `kind` is amount | percent | free_delivery | free_item.
@immutable
class StampCard {
  const StampCard({
    required this.id,
    required this.name,
    required this.kind,
    required this.value,
    required this.stampsRequired,
    required this.stamps,
    required this.filled,
    required this.minSubtotal,
    this.description,
    this.maxDiscount,
    this.brandName,
    this.brandSlug,
    this.brandLogoUrl,
    this.productName,
  });

  factory StampCard.fromJson(Json json) {
    final brand = jsonObject(json['brand']);
    return StampCard(
      id: intOr(json['id']),
      name: stringOr(json['name']),
      description: optString(json['description']),
      kind: stringOr(json['kind'], 'amount'),
      value: intOr(json['value']),
      maxDiscount: optInt(json['max_discount']),
      stampsRequired: intOr(json['required'], 1),
      stamps: intOr(json['stamps']),
      filled: intOr(json['filled']),
      minSubtotal: intOr(json['min_subtotal']),
      brandName: optString(brand['name']),
      brandSlug: optString(brand['slug']),
      brandLogoUrl: optString(brand['logo_url']),
      productName: optString(jsonObject(json['product'])['name']),
    );
  }

  final int id;
  final String name;
  final String? description;
  final String kind;
  final int value;
  final int? maxDiscount;

  /// Stamps that fill the card.
  final int stampsRequired;

  /// Stamps on the current card (0 to [stampsRequired] - 1).
  final int stamps;

  /// Times the customer filled this card.
  final int filled;
  final int minSubtotal;
  final String? brandName;
  final String? brandSlug;
  final String? brandLogoUrl;
  final String? productName;

  int get toGo => (stampsRequired - stamps).clamp(0, stampsRequired);
}

/// A code earned by filling a card: `status` is available | used | expired.
@immutable
class StampCode {
  const StampCode({
    required this.id,
    required this.code,
    required this.name,
    required this.kind,
    required this.status,
    this.expiresAt,
  });

  factory StampCode.fromJson(Json json) => StampCode(
    id: intOr(json['id']),
    code: stringOr(json['code']),
    name: stringOr(json['name']),
    kind: stringOr(json['kind'], 'amount'),
    status: stringOr(json['status'], 'available'),
    expiresAt: optDateTime(json['expires_at']),
  );

  final int id;
  final String code;
  final String name;
  final String kind;
  final String status;
  final DateTime? expiresAt;

  bool get isAvailable => status == 'available';
}
