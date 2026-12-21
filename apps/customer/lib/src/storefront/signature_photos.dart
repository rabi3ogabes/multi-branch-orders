import 'dart:async';
import 'dart:ui' as ui;

import 'package:flutter/services.dart';

/// Real photographs a signature piece is built from: studio cut-outs of the
/// food, shot for the piece, that fall and settle on the same beats as the
/// painted version. A piece without a set keeps its painting.
class SignaturePhotos {
  const SignaturePhotos._(this._images);

  final Map<String, ui.Image> _images;

  /// The cut-out called [name], or null when the set has none.
  ui.Image? operator [](String name) => _images[name];

  /// The cut-outs of each piece, under `assets/signature/<piece>/`.
  static const sets = <String, List<String>>{
    'burger': ['bottom', 'lettuce', 'patty', 'cheese', 'tomato', 'top'],
    'pizza': ['pie', 'board'],
    'sushi': ['board', 'salmon', 'tuna', 'maki_left', 'maki_right', 'chopsticks'],
    'bowl': ['bowl', 'greens', 'avocado', 'chicken', 'tomato'],
  };

  static final _loaded = <String, Future<SignaturePhotos?>>{};

  /// Whether [piece] is built from photographs.
  static bool has(String piece) => sets.containsKey(piece);

  /// The photographs of [piece], decoded once per app run; null when the
  /// piece has none or they cannot be read (the painting stands in).
  static Future<SignaturePhotos?> load(String piece, AssetBundle bundle) {
    final names = sets[piece];
    if (names == null) return Future.value();
    return _loaded[piece] ??= _decode(piece, names, bundle);
  }

  static Future<SignaturePhotos?> _decode(String piece, List<String> names, AssetBundle bundle) async {
    try {
      final images = await Future.wait([for (final name in names) _image(bundle, 'assets/signature/$piece/$name.webp')]);
      return SignaturePhotos._({for (var i = 0; i < names.length; i++) names[i]: images[i]});
    } on Object {
      // Try again next time the piece shows.
      unawaited(_loaded.remove(piece));
      return null;
    }
  }

  static Future<ui.Image> _image(AssetBundle bundle, String asset) async {
    final data = await bundle.load(asset);
    final codec = await ui.instantiateImageCodec(data.buffer.asUint8List(data.offsetInBytes, data.lengthInBytes));
    try {
      return (await codec.getNextFrame()).image;
    } finally {
      codec.dispose();
    }
  }
}
